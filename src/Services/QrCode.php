<?php
declare(strict_types=1);
namespace Torque\Services;

/**
 * Gerador de QR Code local, em PHP puro (sem biblioteca externa).
 *
 * Modo byte (8 bits), correção de erro nível M, versões 1 a 6 — escolhida
 * automaticamente a menor versão que comporta o conteúdo. A capacidade
 * máxima é de 106 bytes (versão 6-M); textos em UTF-8 contam pelos bytes,
 * não pelos caracteres. A máscara (0-7) é a de menor penalidade pelas
 * regras do padrão, e o SVG sai com quiet zone de 4 módulos.
 */
final class QrCode
{
    /** versão => [codewords de dados (total), codewords ECC por bloco, nº de blocos] — nível M */
    private const ECC_M = [
        1 => [16, 10, 1],
        2 => [28, 16, 1],
        3 => [44, 26, 1],
        4 => [64, 18, 2],
        5 => [86, 24, 2],
        6 => [108, 16, 4],
    ];

    /** Centros dos padrões de alinhamento por versão. */
    private const ALIGNMENT = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
    ];

    /** Bits de resto (remainder) por versão. */
    private const REMAINDER_BITS = [1 => 0, 2 => 7, 3 => 7, 4 => 7, 5 => 7, 6 => 7];

    private const MAX_BYTES = 106; // versão 6, nível M, modo byte

    /**
     * Retorna o QR Code como SVG (fundo branco, módulos pretos, quiet zone
     * de 4 módulos). $scale é o tamanho de cada módulo em pixels.
     *
     * @throws \InvalidArgumentException se o conteúdo passar de 106 bytes
     *                                   ou se $scale for menor que 1.
     */
    public static function svg(string $data, int $scale = 6): string
    {
        if ($scale < 1) throw new \InvalidArgumentException('A escala do QR Code deve ser pelo menos 1.');
        $matrix = self::encode($data);
        $size = count($matrix);
        $dim = ($size + 8) * $scale; // + quiet zone de 4 módulos de cada lado

        // Um único path, juntando módulos pretos vizinhos em corridas horizontais.
        $path = '';
        for ($y = 0; $y < $size; $y++) {
            $x = 0;
            while ($x < $size) {
                if (!$matrix[$y][$x]) { $x++; continue; }
                $start = $x;
                while ($x < $size && $matrix[$y][$x]) $x++;
                $px = ($start + 4) * $scale;
                $py = ($y + 4) * $scale;
                $w = ($x - $start) * $scale;
                $path .= "M{$px} {$py}h{$w}v{$scale}h-" . $w . 'Z';
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $dim . '" height="' . $dim
            . '" viewBox="0 0 ' . $dim . ' ' . $dim . '" shape-rendering="crispEdges" role="img" aria-label="QR Code">'
            . '<rect width="' . $dim . '" height="' . $dim . '" fill="#ffffff"/>'
            . '<path d="' . $path . '" fill="#000000"/></svg>';
    }

    /** Matriz de módulos (true = preto), já com máscara e format info. */
    private static function encode(string $data): array
    {
        $len = strlen($data);
        $version = 0;
        foreach (self::ECC_M as $v => [$dataCodewords]) {
            if (4 + 8 + 8 * $len <= $dataCodewords * 8) { $version = $v; break; }
        }
        if ($version === 0) {
            throw new \InvalidArgumentException(
                'Conteúdo longo demais para o QR Code: ' . $len . ' bytes (máximo de ' . self::MAX_BYTES . ' bytes).'
            );
        }
        [$dataCodewords, $eccPerBlock, $numBlocks] = self::ECC_M[$version];

        $codewords = self::dataCodewords($data, $dataCodewords);
        $bits = self::interleavedBits($codewords, $eccPerBlock, $numBlocks)
            . str_repeat('0', self::REMAINDER_BITS[$version]);

        [$base, $isFunction] = self::functionModules($version);
        $best = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $matrix = self::placeData($base, $isFunction, $bits, $mask);
            self::drawFormatBits($matrix, $mask);
            $penalty = self::penalty($matrix);
            if ($penalty < $bestPenalty) { $bestPenalty = $penalty; $best = $matrix; }
        }
        return $best;
    }

    /** Codewords de dados: modo byte, contagem, bytes, terminador e preenchimento EC/11. */
    private static function dataCodewords(string $data, int $capacity): array
    {
        $bits = '0100' . str_pad(decbin(strlen($data)), 8, '0', STR_PAD_LEFT);
        for ($i = 0; $i < strlen($data); $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits))); // terminador
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);           // alinha em byte
        for ($pad = 0xEC; strlen($bits) < $capacity * 8; $pad ^= 0xEC ^ 0x11) {
            $bits .= str_pad(decbin($pad), 8, '0', STR_PAD_LEFT);
        }
        $out = [];
        for ($i = 0; $i < strlen($bits); $i += 8) $out[] = bindec(substr($bits, $i, 8));
        return $out;
    }

    /** Divide em blocos, calcula o ECC de cada um e intercala dados e ECC. */
    private static function interleavedBits(array $data, int $eccPerBlock, int $numBlocks): string
    {
        $perBlock = intdiv(count($data), $numBlocks); // nas versões 1-6/M os blocos são iguais
        $blocks = [];
        $eccs = [];
        for ($b = 0; $b < $numBlocks; $b++) {
            $blocks[] = array_slice($data, $b * $perBlock, $perBlock);
            $eccs[] = self::reedSolomon($blocks[$b], $eccPerBlock);
        }
        $bits = '';
        for ($i = 0; $i < $perBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) $bits .= str_pad(decbin($blocks[$b][$i]), 8, '0', STR_PAD_LEFT);
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) $bits .= str_pad(decbin($eccs[$b][$i]), 8, '0', STR_PAD_LEFT);
        }
        return $bits;
    }

    /** Resto de Reed-Solomon sobre GF(256) com polinômio primitivo 0x11D. */
    private static function reedSolomon(array $data, int $eccLen): array
    {
        // Divisor: produto de (x - α^i) para i = 0..eccLen-1.
        $divisor = array_fill(0, $eccLen, 0);
        $divisor[$eccLen - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $eccLen; $i++) {
            for ($j = 0; $j < $eccLen; $j++) {
                $divisor[$j] = self::gfMultiply($divisor[$j], $root);
                if ($j + 1 < $eccLen) $divisor[$j] ^= $divisor[$j + 1];
            }
            $root = self::gfMultiply($root, 0x02);
        }
        $result = array_fill(0, $eccLen, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            for ($j = 0; $j < $eccLen; $j++) $result[$j] ^= self::gfMultiply($divisor[$j], $factor);
        }
        return $result;
    }

    private static function gfMultiply(int $x, int $y): int
    {
        if ($x === 0 || $y === 0) return 0;
        static $exp = null, $log = null;
        if ($exp === null) {
            $exp = $log = [];
            $v = 1;
            for ($i = 0; $i < 255; $i++) {
                $exp[$i] = $v;
                $log[$v] = $i;
                $v <<= 1;
                if ($v & 0x100) $v ^= 0x11D;
            }
            for ($i = 255; $i < 510; $i++) $exp[$i] = $exp[$i - 255];
        }
        return $exp[$log[$x] + $log[$y]];
    }

    /**
     * Matriz só com os módulos de função (finders, separadores, timing,
     * alinhamento e área reservada do format info) + mapa do que é função.
     * @return array{0: array, 1: array} [módulos, éFunção] indexados [y][x]
     */
    private static function functionModules(int $version): array
    {
        $size = 17 + 4 * $version;
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));
        $set = static function (int $x, int $y, bool $dark) use (&$modules, &$isFunction, $size): void {
            if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                $modules[$y][$x] = $dark;
                $isFunction[$y][$x] = true;
            }
        };

        // Timing patterns (os finders sobrescrevem as pontas depois).
        for ($i = 0; $i < $size; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }
        // Finder patterns com separador (anel de distância 4).
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $set($cx + $dx, $cy + $dy, $dist !== 2 && $dist !== 4);
                }
            }
        }
        // Alignment patterns (pulando os que cairiam sobre os finders).
        $centers = self::ALIGNMENT[$version];
        $last = count($centers) - 1;
        foreach ($centers as $iy => $cy) {
            foreach ($centers as $ix => $cx) {
                if (($ix === 0 && $iy === 0) || ($ix === 0 && $iy === $last) || ($ix === $last && $iy === 0)) continue;
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        // Reserva a área do format info (valor provisório, máscara 0).
        self::drawFormatBits($modules, 0, $isFunction);
        return [$modules, $isFunction];
    }

    /** Format info de 15 bits: nível M (00) + máscara, BCH (15,5), XOR 0x5412. */
    private static function drawFormatBits(array &$modules, int $mask, ?array &$isFunction = null): void
    {
        $size = count($modules);
        $data = $mask; // indicador do nível M é 00, então (00 << 3) | máscara
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $get = static fn(int $i): bool => (($bits >> $i) & 1) === 1;
        $set = static function (int $x, int $y, bool $dark) use (&$modules, &$isFunction): void {
            $modules[$y][$x] = $dark;
            if ($isFunction !== null) $isFunction[$y][$x] = true;
        };

        // Primeira cópia, ao redor do finder superior esquerdo.
        for ($i = 0; $i <= 5; $i++) $set(8, $i, $get($i));
        $set(8, 7, $get(6));
        $set(8, 8, $get(7));
        $set(7, 8, $get(8));
        for ($i = 9; $i < 15; $i++) $set(14 - $i, 8, $get($i));
        // Segunda cópia, dividida entre os outros dois finders.
        for ($i = 0; $i < 8; $i++) $set($size - 1 - $i, 8, $get($i));
        for ($i = 8; $i < 15; $i++) $set(8, $size - 15 + $i, $get($i));
        $set(8, $size - 8, true); // módulo escuro fixo
    }

    /** Coloca os bits em zigue-zague a partir do canto inferior direito, aplicando a máscara. */
    private static function placeData(array $modules, array $isFunction, string $bits, int $mask): array
    {
        $size = count($modules);
        $i = 0;
        $total = strlen($bits);
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5; // pula a coluna do timing vertical
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $size - 1 - $vert : $vert;
                    if (!$isFunction[$y][$x]) {
                        $dark = $i < $total && $bits[$i] === '1';
                        if (self::maskBit($mask, $x, $y)) $dark = !$dark;
                        $modules[$y][$x] = $dark;
                        $i++;
                    }
                }
            }
        }
        return $modules;
    }

    private static function maskBit(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
            5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
            6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
            7 => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
            default => false,
        };
    }

    /** Penalidade total pelas 4 regras do padrão (menor = máscara melhor). */
    private static function penalty(array $m): int
    {
        $size = count($m);
        $result = 0;

        // Regras 1 e 3 nas linhas e depois nas colunas.
        for ($pass = 0; $pass < 2; $pass++) {
            for ($a = 0; $a < $size; $a++) {
                $runColor = false;
                $runLen = 0;
                $history = array_fill(0, 7, 0);
                for ($b = 0; $b < $size; $b++) {
                    $dark = $pass === 0 ? $m[$a][$b] : $m[$b][$a];
                    if ($dark === $runColor) {
                        $runLen++;
                        if ($runLen === 5) $result += 3;
                        elseif ($runLen > 5) $result++;
                    } else {
                        self::addHistory($runLen, $history, $size);
                        if (!$runColor) $result += self::countFinderLike($history) * 40;
                        $runColor = $dark;
                        $runLen = 1;
                    }
                }
                // Termina a linha/coluna: fecha a corrida e conta o padrão.
                if ($runColor) {
                    self::addHistory($runLen, $history, $size);
                    $runLen = 0;
                }
                self::addHistory($runLen + $size, $history, $size);
                $result += self::countFinderLike($history) * 40;
            }
        }

        // Regra 2: blocos 2x2 da mesma cor.
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                if ($m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                    $result += 3;
                }
            }
        }

        // Regra 4: proporção de módulos pretos perto de 50%.
        $dark = 0;
        foreach ($m as $row) foreach ($row as $cell) if ($cell) $dark++;
        $total = $size * $size;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;
        $result += max(0, $k) * 10;

        return $result;
    }

    private static function addHistory(int $run, array &$history, int $size): void
    {
        if ($history[0] === 0) $run += $size; // corrida inicial encostada na borda
        array_unshift($history, $run);
        array_pop($history);
    }

    /** Padrão tipo finder 1:1:3:1:1 com 4 módulos claros de um dos lados. */
    private static function countFinderLike(array $h): int
    {
        $n = $h[1];
        $core = $n > 0 && $h[2] === $n && $h[3] === $n * 3 && $h[4] === $n && $h[5] === $n;
        if (!$core) return 0;
        return ($h[0] >= $n * 4 && $h[6] >= $n ? 1 : 0)
            + ($h[6] >= $n * 4 && $h[0] >= $n ? 1 : 0);
    }
}
