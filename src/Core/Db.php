<?php
declare(strict_types=1);
namespace Torque\Core;
use PDO;

final class Db
{
    private static ?PDO $pdo = null;
    /** Caminho do banco: TORQUE_DB é sobrescrita explícita (testes/ambientes
        configurados). Sem ela, demo e produção usam arquivos diferentes;
        produção exige TORQUE_PRODUCTION_DB e nunca cai no banco demo. */
    public static function resolvePath(?bool $demoMode = null): string
    {
        $cfg = torque_config();
        $demo = $demoMode ?? (bool)($cfg['demo_mode'] ?? true);
        $demoPath = (string)$cfg['db_demo'];
        $explicit = trim((string)(getenv('TORQUE_DB') ?: ''));
        if ($demo) return $explicit !== '' ? $explicit : $demoPath;
        // Produção: TORQUE_DB e TORQUE_PRODUCTION_DB passam pelas MESMAS
        // validações. TORQUE_DB temporário válido (testes/ambientes
        // configurados) continua aceito; demo, legado e public/ nunca.
        $prodEnv = trim((string)(getenv('TORQUE_PRODUCTION_DB') ?: ($cfg['db_production'] ?? '')));
        if ($explicit !== '' && $prodEnv !== '' && !self::samePath($explicit, $prodEnv))
            throw new \RuntimeException('Configuração ambígua: TORQUE_DB e TORQUE_PRODUCTION_DB apontam para bancos diferentes em produção.');
        $prod = $explicit !== '' ? $explicit : $prodEnv;
        if ($prod === '')
            throw new \RuntimeException('Produção exige TORQUE_PRODUCTION_DB (ou TORQUE_DB) com o caminho explícito do banco de produção.');
        if (self::samePath($prod, $demoPath))
            throw new \RuntimeException('Produção não pode usar o banco de demonstração.');
        if (self::samePath($prod, (string)$cfg['db_legacy']))
            throw new \RuntimeException('Produção não pode usar o banco legado.');
        $public = dirname(__DIR__, 2) . '/public';
        if (str_starts_with(self::canonicalPath($prod), self::canonicalPath($public) . '/'))
            throw new \RuntimeException('O banco de produção não pode ficar dentro da raiz pública (public/).');
        return $prod;
    }
    /** Normaliza e resolve symlinks do trecho existente do caminho, para
        um link simbólico não disfarçar demo/legado/public. Arquivo ainda
        inexistente em diretório válido (ex.: temporário) continua aceito. */
    private static function canonicalPath(string $path): string
    {
        $normalized = self::normalizePath($path);
        $rest = [];
        $cursor = $normalized;
        while ($cursor !== '/' && !file_exists($cursor) && !is_link($cursor)) {
            $rest[] = basename($cursor);
            $cursor = dirname($cursor);
        }
        $real = realpath($cursor);
        if ($real === false && is_link($cursor)) {
            // Symlink pendurado (alvo ainda inexistente): segue o destino.
            $target = (string)readlink($cursor);
            if (!str_starts_with($target, '/')) $target = dirname($cursor) . '/' . $target;
            $real = self::canonicalPath($target);
        }
        $base = $real !== false ? str_replace('\\', '/', $real) : $cursor;
        if ($rest) $base = rtrim($base, '/') . '/' . implode('/', array_reverse($rest));
        return self::normalizePath($base);
    }
    private static function normalizePath(string $path): string
    {
        if (!str_starts_with($path, '/')) $path = dirname(__DIR__, 2) . '/' . $path;
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') continue;
            if ($part === '..') { array_pop($parts); continue; }
            $parts[] = $part;
        }
        return '/' . implode('/', $parts);
    }
    private static function samePath(string $a, string $b): bool
    { return self::canonicalPath($a) === self::canonicalPath($b); }

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;
        $path = self::resolvePath();
        $dir = dirname($path);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        // Preserva os dados já publicados: na primeira abertura do banco demo
        // novo, copia o banco legado (torque.sqlite) sem apagar o original.
        $cfg = torque_config();
        if (!getenv('TORQUE_DB') && ($cfg['demo_mode'] ?? true)
            && !is_file($path) && is_file((string)$cfg['db_legacy'])) {
            copy((string)$cfg['db_legacy'], $path);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys=ON');
        $pdo->exec('PRAGMA journal_mode=WAL');
        $pdo->exec('PRAGMA busy_timeout=5000');
        self::$pdo = $pdo;
        self::migrate($pdo);
        return $pdo;
    }
    public static function resetForTests(): void { self::$pdo = null; }

    private static function migrate(PDO $pdo): void
    {
        $demoSeed = (bool)(torque_config()['demo_mode'] ?? true);
        $pdo->exec("CREATE TABLE IF NOT EXISTS meta(key TEXT PRIMARY KEY, value TEXT NOT NULL)");
        $schema = [
        "CREATE TABLE IF NOT EXISTS mechanics(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,role TEXT NOT NULL,zone TEXT NOT NULL CHECK(zone IN('carro','moto','ambos')),skills TEXT NOT NULL,active INTEGER NOT NULL DEFAULT 1,work_days TEXT NOT NULL DEFAULT '1,2,3,4,5,6',start_time TEXT NOT NULL DEFAULT '08:00',end_time TEXT NOT NULL DEFAULT '18:00',lunch_start TEXT NOT NULL DEFAULT '12:00',lunch_end TEXT NOT NULL DEFAULT '13:00',photo TEXT NOT NULL DEFAULT 'equipe.webp')",
        "CREATE TABLE IF NOT EXISTS services(id INTEGER PRIMARY KEY AUTOINCREMENT,zone TEXT NOT NULL CHECK(zone IN('carro','moto')),name TEXT NOT NULL,slug TEXT NOT NULL UNIQUE,description TEXT NOT NULL,duration_minutes INTEGER NOT NULL CHECK(duration_minutes>0),specialty TEXT NOT NULL,active INTEGER NOT NULL DEFAULT 1)",
        "CREATE TABLE IF NOT EXISTS customers(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,phone TEXT NOT NULL,email TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS vehicles(id INTEGER PRIMARY KEY AUTOINCREMENT,customer_id INTEGER NOT NULL REFERENCES customers(id),zone TEXT NOT NULL,brand TEXT NOT NULL,model TEXT NOT NULL,year INTEGER,plate TEXT,km INTEGER)",
        "CREATE TABLE IF NOT EXISTS appointments(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT NOT NULL UNIQUE,customer_id INTEGER NOT NULL REFERENCES customers(id),vehicle_id INTEGER REFERENCES vehicles(id),service_id INTEGER NOT NULL REFERENCES services(id),mechanic_id INTEGER NOT NULL REFERENCES mechanics(id),date TEXT NOT NULL,start_time TEXT NOT NULL,end_time TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'confirmado',notes TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT NOT NULL UNIQUE,appointment_id INTEGER REFERENCES appointments(id),customer_id INTEGER NOT NULL REFERENCES customers(id),vehicle_id INTEGER NOT NULL REFERENCES vehicles(id),service_id INTEGER REFERENCES services(id),mechanic_id INTEGER REFERENCES mechanics(id),stage TEXT NOT NULL DEFAULT 'recebido',budget_cents INTEGER NOT NULL DEFAULT 0,budget_approved INTEGER NOT NULL DEFAULT 0,diagnosis TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS order_items(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,description TEXT NOT NULL,qty INTEGER NOT NULL DEFAULT 1,amount_cents INTEGER NOT NULL DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS parts(id INTEGER PRIMARY KEY AUTOINCREMENT,sku TEXT NOT NULL UNIQUE,name TEXT NOT NULL,zone TEXT NOT NULL,stock INTEGER NOT NULL DEFAULT 0,min_stock INTEGER NOT NULL DEFAULT 2,cost_cents INTEGER NOT NULL DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS stock_moves(id INTEGER PRIMARY KEY AUTOINCREMENT,part_id INTEGER NOT NULL REFERENCES parts(id),qty INTEGER NOT NULL,reason TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS payments(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL REFERENCES orders(id),amount_cents INTEGER NOT NULL CHECK(amount_cents>0),method TEXT NOT NULL,paid_at TEXT NOT NULL,note TEXT)",
        "CREATE TABLE IF NOT EXISTS expenses(id INTEGER PRIMARY KEY AUTOINCREMENT,description TEXT NOT NULL,category TEXT NOT NULL,amount_cents INTEGER NOT NULL CHECK(amount_cents>0),paid_at TEXT NOT NULL)",
        "CREATE TABLE IF NOT EXISTS contact_messages(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,email TEXT NOT NULL,phone TEXT,message TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'nova',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS rate_limits(bucket TEXT PRIMARY KEY,count INTEGER NOT NULL,window_start INTEGER NOT NULL)",
        "CREATE INDEX IF NOT EXISTS idx_appt_mechanic_date ON appointments(mechanic_id,date,status)",
        "CREATE INDEX IF NOT EXISTS idx_orders_stage ON orders(stage)",
        "CREATE INDEX IF NOT EXISTS idx_payments_paid ON payments(paid_at)",
        "CREATE TABLE IF NOT EXISTS order_events(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,title TEXT NOT NULL,note TEXT,photo TEXT,author TEXT NOT NULL DEFAULT 'Oficina',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE INDEX IF NOT EXISTS idx_events_order ON order_events(order_id,created_at)",
        "CREATE TABLE IF NOT EXISTS diagnostic_results(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT NOT NULL UNIQUE,zone TEXT NOT NULL,symptoms TEXT,result_json TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS reviews(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id),mechanic_id INTEGER,customer_id INTEGER,stars INTEGER NOT NULL CHECK(stars BETWEEN 1 AND 5),comment TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS club_points(id INTEGER PRIMARY KEY AUTOINCREMENT,customer_id INTEGER NOT NULL REFERENCES customers(id),points INTEGER NOT NULL,reason TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS referrals(id INTEGER PRIMARY KEY AUTOINCREMENT,referrer_id INTEGER NOT NULL REFERENCES customers(id),referred_phone TEXT NOT NULL UNIQUE,discount_pct INTEGER NOT NULL DEFAULT 15,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS km_reminders(id INTEGER PRIMARY KEY AUTOINCREMENT,vehicle_id INTEGER NOT NULL REFERENCES vehicles(id),current_km INTEGER NOT NULL,every_km INTEGER NOT NULL,next_km INTEGER NOT NULL,phone TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS checklist_items(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,category TEXT NOT NULL,item TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pendente',photo TEXT)",
        "CREATE TABLE IF NOT EXISTS warranties(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id),code TEXT NOT NULL UNIQUE,months INTEGER NOT NULL DEFAULT 6,coverage TEXT NOT NULL,valid_until TEXT NOT NULL)",
        "CREATE TABLE IF NOT EXISTS signatures(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id),name TEXT NOT NULL,signature TEXT NOT NULL,signed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS flow_blocks(id INTEGER PRIMARY KEY AUTOINCREMENT,slug TEXT NOT NULL UNIQUE,title TEXT NOT NULL,message TEXT NOT NULL,x INTEGER NOT NULL DEFAULT 40,y INTEGER NOT NULL DEFAULT 40,updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS fleet_vehicles(id INTEGER PRIMARY KEY AUTOINCREMENT,company TEXT NOT NULL,plate TEXT NOT NULL,model TEXT NOT NULL,zone TEXT NOT NULL DEFAULT 'carro',km INTEGER NOT NULL,next_service_km INTEGER NOT NULL,next_service_date TEXT NOT NULL)",
        "CREATE TABLE IF NOT EXISTS vehicle_offers(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT NOT NULL UNIQUE,name TEXT NOT NULL,phone TEXT NOT NULL,zone TEXT NOT NULL,brand TEXT NOT NULL,model TEXT NOT NULL,year INTEGER NOT NULL,km INTEGER NOT NULL,condition TEXT NOT NULL,asking_cents INTEGER,estimate_min_cents INTEGER NOT NULL,estimate_max_cents INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'nova',notes TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS part_requests(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT NOT NULL UNIQUE,part_id INTEGER NOT NULL REFERENCES parts(id),name TEXT NOT NULL,phone TEXT NOT NULL,qty INTEGER NOT NULL DEFAULT 1,status TEXT NOT NULL DEFAULT 'reservada',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS part_tradeins(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT NOT NULL UNIQUE,name TEXT NOT NULL,phone TEXT NOT NULL,part_id INTEGER REFERENCES parts(id),category TEXT NOT NULL,condition TEXT NOT NULL,discount_pct INTEGER NOT NULL,credit_cents INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'nova',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE IF NOT EXISTS simulations(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT NOT NULL UNIQUE,zone TEXT NOT NULL,brand TEXT,model TEXT,year INTEGER,km INTEGER NOT NULL,last_km INTEGER NOT NULL DEFAULT 0,usage TEXT NOT NULL DEFAULT 'urbano',symptoms TEXT,plan_json TEXT NOT NULL,estimate_min INTEGER NOT NULL DEFAULT 0,estimate_max INTEGER NOT NULL DEFAULT 0,total_mins INTEGER NOT NULL DEFAULT 0,service_id INTEGER,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        ];
        foreach ($schema as $sql) $pdo->exec($sql);
        // v2: eventos da garagem viva em bancos já existentes (uma vez)
        if ($demoSeed && $pdo->query("SELECT value FROM meta WHERE key='seed_version'")->fetchColumn() === '1'
            && (int)$pdo->query('SELECT COUNT(*) FROM order_events')->fetchColumn() === 0) {
            self::seedEvents($pdo);
            $pdo->exec("UPDATE meta SET value='2' WHERE key='seed_version'");
        }
        $v = $pdo->query("SELECT value FROM meta WHERE key='seed_version'")->fetchColumn();
        if (!$demoSeed) {
            // Produção: schema/migrações apenas, nenhum registro fictício.
            $pdo->exec("INSERT INTO meta(key,value) VALUES('seed_version','production'),('market_version','production'),('extras_version','production') ON CONFLICT(key) DO NOTHING");
        } elseif ($v !== '1' && $v !== '2') {
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                $v = $pdo->query("SELECT value FROM meta WHERE key='seed_version'")->fetchColumn();
                if ($v !== '1' && $v !== '2') { self::seed($pdo); self::seedEvents($pdo); $pdo->exec("INSERT INTO meta(key,value) VALUES('seed_version','2') ON CONFLICT(key) DO UPDATE SET value='2'"); }
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        }
        self::ensureMarketColumns($pdo); self::ensureExtrasColumns($pdo);
        if ($demoSeed && $pdo->query("SELECT value FROM meta WHERE key='market_version'")->fetchColumn() !== '4') {
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                self::ensureMarketColumns($pdo); self::ensureExtrasColumns($pdo);
        if ($demoSeed && $pdo->query("SELECT value FROM meta WHERE key='market_version'")->fetchColumn() !== '4') {
                    self::seedMarket($pdo);
                    $pdo->exec("INSERT INTO meta(key,value) VALUES('market_version','4') ON CONFLICT(key) DO UPDATE SET value='4'");
                }
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        }
        if ($demoSeed && $pdo->query("SELECT value FROM meta WHERE key='extras_version'")->fetchColumn() !== '3') {
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                if ($demoSeed && $pdo->query("SELECT value FROM meta WHERE key='extras_version'")->fetchColumn() !== '3') {
                    self::seedExtras($pdo);
                    $pdo->exec("INSERT INTO meta(key,value) VALUES('extras_version','3') ON CONFLICT(key) DO UPDATE SET value='3'");
                }
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        }
        self::migrateAudit($pdo);
        self::migrateFinal($pdo);
    }

    /** Migração v5 (auditoria): idempotente, transacional, preserva registros. */
    private static function migrateAudit(PDO $pdo): void
    {
        if ($pdo->query("SELECT value FROM meta WHERE key='audit_version'")->fetchColumn() === '5') return;
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ($pdo->query("SELECT value FROM meta WHERE key='audit_version'")->fetchColumn() === '5') { $pdo->exec('COMMIT'); return; }
            $add = function (string $table, string $col, string $def) use ($pdo): void {
                $cols = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(), 'name');
                if (!in_array($col, $cols, true)) $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
            };
            $add('orders','history_token_hash','TEXT');
            $add('orders','history_token_enc','TEXT');
            $add('orders','history_revoked','INTEGER NOT NULL DEFAULT 0');
            $add('orders','delivered_at','TEXT');
            $add('orders','discount_cents','INTEGER NOT NULL DEFAULT 0');
            $add('orders','credit_cents','INTEGER NOT NULL DEFAULT 0');
            $add('orders','benefits_applied','INTEGER NOT NULL DEFAULT 0');
            $add('payments','idempotency_key','TEXT');
            $add('signatures','budget_cents','INTEGER');
            $add('signatures','ip_hash','TEXT');
            $add('referrals','status',"TEXT NOT NULL DEFAULT 'pendente'");
            $add('referrals','applied_order_id','INTEGER');
            $add('referrals','used_at','TEXT');
            $add('km_reminders','status',"TEXT NOT NULL DEFAULT 'ativo'");
            $add('warranties','starts_at','TEXT');
            $add('fleet_vehicles','last_service_km','INTEGER');
            $add('fleet_vehicles','last_service_date','TEXT');
            $add('appointments','converted_order_id','INTEGER');
            $pdo->exec("CREATE TABLE IF NOT EXISTS admin_users(id INTEGER PRIMARY KEY AUTOINCREMENT,username TEXT NOT NULL UNIQUE,password_hash TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS refunds(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER NOT NULL REFERENCES orders(id),amount_cents INTEGER NOT NULL CHECK(amount_cents>0),method TEXT NOT NULL,paid_at TEXT NOT NULL,note TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS club_redemptions(id INTEGER PRIMARY KEY AUTOINCREMENT,customer_id INTEGER NOT NULL REFERENCES customers(id),order_id INTEGER REFERENCES orders(id),points INTEGER NOT NULL,credit_cents INTEGER NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS benefit_ledger(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER REFERENCES orders(id),customer_id INTEGER,kind TEXT NOT NULL,amount_cents INTEGER NOT NULL,detail TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_orders_appointment ON orders(appointment_id) WHERE appointment_id IS NOT NULL");
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_payments_idem ON payments(idempotency_key) WHERE idempotency_key IS NOT NULL");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id,stage)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_appointments_customer ON appointments(customer_id,date)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_refunds_order ON refunds(order_id)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_km_next ON km_reminders(next_km,status)");
            // foto genérica não é evidência individual
            $pdo->exec("UPDATE checklist_items SET photo=NULL WHERE photo IN('/assets/img/carro.webp','/assets/img/moto.webp','/assets/img/equipe.webp')");
            // garantia só após entrega: marca início nas já entregues
            $pdo->exec("UPDATE warranties SET starts_at=COALESCE(starts_at,(SELECT updated_at FROM orders WHERE orders.id=warranties.order_id)) WHERE order_id IN (SELECT id FROM orders WHERE stage='entregue')");
            $pdo->exec("INSERT INTO meta(key,value) VALUES('audit_version','5') ON CONFLICT(key) DO UPDATE SET value='5'");
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    /** Migração v6: histórico de aprovações (clique × assinatura desenhada),
        com invalidação quando o orçamento muda. Idempotente/transacional. */
    private static function migrateFinal(PDO $pdo): void
    {
        if ($pdo->query("SELECT value FROM meta WHERE key='final_version'")->fetchColumn() === '6') return;
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ($pdo->query("SELECT value FROM meta WHERE key='final_version'")->fetchColumn() === '6') { $pdo->exec('COMMIT'); return; }
            $cols = array_column($pdo->query('PRAGMA table_info(signatures)')->fetchAll(), 'name');
            if (!in_array('method', $cols, true))
                $pdo->exec("ALTER TABLE signatures ADD COLUMN method TEXT NOT NULL DEFAULT 'assinatura_desenhada'");
            if (!in_array('status', $cols, true))
                $pdo->exec("ALTER TABLE signatures ADD COLUMN status TEXT NOT NULL DEFAULT 'valida'");
            $pdo->exec("CREATE TABLE IF NOT EXISTS budget_approvals(
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL REFERENCES orders(id),
                method TEXT NOT NULL CHECK(method IN('clique','assinatura_desenhada')),
                name TEXT NOT NULL, budget_cents INTEGER NOT NULL,
                signature TEXT, ip_hash TEXT,
                status TEXT NOT NULL DEFAULT 'valida' CHECK(status IN('valida','invalidada')),
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                invalidated_at TEXT, invalidation_reason TEXT)");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_approvals_order ON budget_approvals(order_id,status,created_at)');
            // Backfill: assinatura antiga só vira aceite válido se o valor bate
            // com o orçamento atual aprovado; senão entra já invalidada.
            $rows = $pdo->query('SELECT s.*,o.budget_cents current_cents,o.budget_approved FROM signatures s JOIN orders o ON o.id=s.order_id')->fetchAll();
            $ins = $pdo->prepare('INSERT INTO budget_approvals(order_id,method,name,budget_cents,signature,ip_hash,status,created_at,invalidated_at,invalidation_reason) VALUES(?,?,?,?,?,?,?,?,?,?)');
            foreach ($rows as $r) {
                $valid = (int)$r['budget_approved'] === 1 && $r['budget_cents'] !== null
                    && (int)$r['budget_cents'] === (int)$r['current_cents'];
                $ins->execute([$r['order_id'],'assinatura_desenhada',$r['name'],
                    (int)($r['budget_cents'] ?? $r['current_cents']),$r['signature'],$r['ip_hash'] ?? null,
                    $valid ? 'valida' : 'invalidada', $r['signed_at'],
                    $valid ? null : date('Y-m-d H:i:s'),
                    $valid ? null : 'Orçamento atual difere do valor assinado (migração v6).']);
                if (!$valid) $pdo->prepare("UPDATE signatures SET status='invalidada' WHERE id=?")->execute([$r['id']]);
            }
            // Ordens já aprovadas antes da v6 (ex.: demo) ganham o registro do
            // aceite vigente pelo valor atual, para a interface ser coerente.
            $legacy = $pdo->query("SELECT o.id,o.budget_cents,o.updated_at,c.name FROM orders o JOIN customers c ON c.id=o.customer_id
                WHERE o.budget_approved=1 AND o.budget_cents>0 AND o.stage<>'cancelado'
                AND NOT EXISTS (SELECT 1 FROM budget_approvals a WHERE a.order_id=o.id AND a.status='valida')")->fetchAll();
            $insLegacy = $pdo->prepare("INSERT INTO budget_approvals(order_id,method,name,budget_cents,ip_hash,created_at) VALUES(?,'clique',?,?,NULL,?)");
            foreach ($legacy as $r) $insLegacy->execute([$r['id'],$r['name'],$r['budget_cents'],$r['updated_at']]);
            $pdo->exec("INSERT INTO meta(key,value) VALUES('final_version','6') ON CONFLICT(key) DO UPDATE SET value='6'");
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    private static function ensureMarketColumns(PDO $pdo): void
    {
        $cols = array_column($pdo->query('PRAGMA table_info(parts)')->fetchAll(), 'name');
        foreach (['system'=>"TEXT NOT NULL DEFAULT 'geral'",'application'=>"TEXT NOT NULL DEFAULT 'Aplicação geral'",'sale_cents'=>'INTEGER NOT NULL DEFAULT 0'] as $col=>$def)
            if (!in_array($col,$cols,true)) $pdo->exec("ALTER TABLE parts ADD COLUMN $col $def");
    }
    private static function ensureExtrasColumns(PDO $pdo): void
    {
        $cols = array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(), 'name');
        if (!in_array('referral_code', $cols, true)) $pdo->exec('ALTER TABLE customers ADD COLUMN referral_code TEXT');
    }
    private static function seedMarket(PDO $pdo): void
    {
        self::ensureMarketColumns($pdo);
        $pdo->exec("UPDATE parts SET sale_cents=CAST(cost_cents*1.45 AS INTEGER) WHERE sale_cents=0");
        $catalog = [
            ['INJ-BICO4','Bico injetor multiponto (unidade)','carro',14,4,18900,'injecao','Carros flex 1.0–2.0, conferir código'],
            ['INJ-BOMBA','Bomba de combustível elétrica','carro',6,3,42000,'injecao','Tanque interno, carros nacionais'],
            ['INJ-SENSOR','Sensor de rotação / fase','carro',9,4,14500,'injecao','Diagnóstico com scanner incluso na troca'],
            ['INJ-TBI','Corpo de borboleta eletrônico','carro',3,2,78000,'injecao','Recondicionado com garantia demo'],
            ['INJ-MOTO','Bico injetor de moto','moto',11,4,16500,'injecao','CG, Titan, Fan, Bros e similares'],
            ['INJ-PRESS','Regulador de pressão de combustível','ambos',8,3,9800,'injecao','Carro e moto injetados'],
            ['CARB-KIT','Kit reparo de carburador','carro',7,3,8900,'carburado','Juntas, agulha, boia e giclês'],
            ['CARB-COMPL','Carburador completo recondicionado','carro',2,1,65000,'carburado','Base de troca: deixe o velho e ganhe desconto'],
            ['CARB-MOTO','Carburador de moto 150/160','moto',5,2,28900,'carburado','Base de troca aceita'],
            ['CARB-GICLE','Jogo de giclês e agulha','ambos',16,6,4500,'carburado','Acerto de mistura na bancada'],
            ['CARB-DIAF','Diafragma de carburador a vácuo','moto',4,3,7200,'carburado','Motos carburadas a vácuo'],
            ['CARB-FILTRO','Filtro de combustível carburado','ambos',22,8,2900,'carburado','Linha de alimentação antiga'],
        ];
        $st = $pdo->prepare('INSERT OR IGNORE INTO parts(sku,name,zone,stock,min_stock,cost_cents,system,application,sale_cents) VALUES(?,?,?,?,?,?,?,?,?)');
        foreach ($catalog as $p) $st->execute([$p[0],$p[1],$p[2],$p[3],$p[4],$p[5],$p[6],$p[7],(int)round($p[5]*1.45)]);
        if ((int)$pdo->query('SELECT COUNT(*) FROM vehicle_offers')->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO vehicle_offers(code,name,phone,zone,brand,model,year,km,condition,estimate_min_cents,estimate_max_cents,status,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute(['COMPRA-DEMO','Vendedor Demonstração','81999990009','moto','Honda','Titan 160',2019,62000,'regular',980000,1240000,'avaliando','Exemplo fictício para o professor testar o painel.']);
        }
    }

    private static function seedExtras(PDO $pdo): void
    {
        self::ensureExtrasColumns($pdo);
        foreach ($pdo->query('SELECT id FROM customers WHERE referral_code IS NULL')->fetchAll() as $c)
            $pdo->prepare('UPDATE customers SET referral_code=? WHERE id=?')->execute(['TORQUE' . str_pad((string)$c['id'], 4, '0', STR_PAD_LEFT), $c['id']]);
        if ((int)$pdo->query('SELECT COUNT(*) FROM flow_blocks')->fetchColumn() === 0) {
            $blocks = [
                ['saudacao','Saudação','Olá! Sou o assistente demonstrativo da Torque. Quer simular a revisão ou acompanhar seu veículo?',40,40],
                ['simulador','Simulador','Informe a zona e o km que eu monto seu plano: item a item, peça no estoque e horário real.',300,40],
                ['garagem','Garagem viva','Veja os elevadores ao vivo: etapa, mecânico e progresso de cada ordem.',560,40],
                ['agendar','Agendar','Escolha serviço, mecânico e horário livre de verdade — sem sobreposição.',40,220],
                ['acompanhar','Acompanhar','Código da ordem + telefone e você vê foto da bancada, orçamento e saldo.',300,220],
                ['clube','Clube Torque','Cada R$1 pago vira 1 ponto. Indique um amigo: ele ganha 15%, você ganha 200 pontos.',560,220],
                ['humano','Humano / WhatsApp','Quer falar com a oficina? WhatsApp demonstrativo no rodapé (número fictício).',300,400],
            ];
            $st = $pdo->prepare('INSERT INTO flow_blocks(slug,title,message,x,y) VALUES(?,?,?,?,?)');
            foreach ($blocks as $b) $st->execute($b);
        }
        // Tratamento "você" (19/12/2026): atualiza só os textos-padrão antigos
        // ainda intactos no banco ao vivo, preservando edições feitas na Teia.
        $voceFlow = [
            ['saudacao','Fala! Sou o assistente demonstrativo da Torque. Quer simular a revisão ou acompanhar teu veículo?','Olá! Sou o assistente demonstrativo da Torque. Quer simular a revisão ou acompanhar seu veículo?'],
            ['simulador','Me diz a zona e o km que eu monto teu plano: item a item, peça no estoque e horário real.','Informe a zona e o km que eu monto seu plano: item a item, peça no estoque e horário real.'],
            ['garagem','Olha os elevadores ao vivo: etapa, mecânico e progresso de cada ordem.','Veja os elevadores ao vivo: etapa, mecânico e progresso de cada ordem.'],
            ['agendar','Escolhe serviço, mecânico e horário livre de verdade — sem sobreposição.','Escolha serviço, mecânico e horário livre de verdade — sem sobreposição.'],
            ['acompanhar','Código da ordem + telefone e tu vê foto da bancada, orçamento e saldo.','Código da ordem + telefone e você vê foto da bancada, orçamento e saldo.'],
            ['clube','Cada R$1 pago vira 1 ponto. Indica um amigo: ele ganha 15%, tu ganha 200 pontos.','Cada R$1 pago vira 1 ponto. Indique um amigo: ele ganha 15%, você ganha 200 pontos.'],
        ];
        $updFlow = $pdo->prepare('UPDATE flow_blocks SET message=? WHERE slug=? AND message=?');
        foreach ($voceFlow as [$slug,$old,$new]) $updFlow->execute([$new,$slug,$old]);
        $pdo->prepare("UPDATE services SET description='Retentores, óleo de bengala e regulagem para o seu peso e uso.' WHERE slug='suspensao-moto' AND description='Retentores, óleo de bengala e regulagem para o teu peso e uso.'")->execute();
        if ((int)$pdo->query('SELECT COUNT(*) FROM fleet_vehicles')->fetchColumn() === 0) {
            $today = new \DateTimeImmutable('today', new \DateTimeZone('America/Recife'));
            $fleet = [
                ['Entrega Rápida PE','ENT1A01','Honda CG 160','moto',48200,50000,$today->modify('+5 days')],
                ['Entrega Rápida PE','ENT1A02','Honda CG 160','moto',39100,40000,$today->modify('+40 days')],
                ['Distribuidora Sul','DIS2B10','Fiat Strada','carro',88400,90000,$today->modify('+12 days')],
                ['Distribuidora Sul','DIS2B11','VW Saveiro','carro',61200,70000,$today->modify('+70 days')],
                ['Clínica Vet Vida','VET3C20','Toyota Corolla','carro',45200,50000,$today->modify('+90 days')],
            ];
            $st = $pdo->prepare('INSERT INTO fleet_vehicles(company,plate,model,zone,km,next_service_km,next_service_date) VALUES(?,?,?,?,?,?,?)');
            foreach ($fleet as $f) $st->execute([$f[0],$f[1],$f[2],$f[3],$f[4],$f[5],$f[6]->format('Y-m-d')]);
        }
        // Checklist de 50 itens + garantia por ordem (uma vez)
        $cats = [
            'Motor'=>['Óleo e nível','Filtro de óleo','Filtro de ar','Velas','Correia/corrente de comando','Vazamentos','Arrefecimento','Mangueiras','Coxins','Marcha lenta'],
            'Freios'=>['Pastilhas dianteiras','Pastilhas traseiras','Discos','Fluido DOT','Mangueiras de freio','Freio de estacionamento','ABS (scanner)','Pedal/manete','Pinças','Teste de frenagem'],
            'Suspensão e direção'=>['Amortecedores','Molas','Buchas','Pivôs','Terminais de direção','Caixa de direção','Alinhamento','Balanceamento','Pneus e calibragem','Rolamentos de roda'],
            'Elétrica e injeção'=>['Bateria e carga','Alternador/estator','Motor de partida','Sensores (scanner)','Bicos injetores','Iluminação','Buzina','Chicote e conectores','Fusíveis','Painel e luzes de aviso'],
            'Carroceria e segurança'=>['Cintos','Vidros e travas','Limpadores','Faróis e lanternas','Retrovisores','Portas e fechaduras','Estepe e macaco','Triângulo','Extintor (validade)','Teste final de rua'],
        ];
        $orders = $pdo->query('SELECT o.id,o.code,o.stage,v.zone FROM orders o JOIN vehicles v ON v.id=o.vehicle_id')->fetchAll();
        $chk = $pdo->prepare('INSERT INTO checklist_items(order_id,category,item,status,photo) VALUES(?,?,?,?,?)');
        $war = $pdo->prepare('INSERT OR IGNORE INTO warranties(order_id,code,months,coverage,valid_until) VALUES(?,?,?,?,?)');
        foreach ($orders as $o) {
            if ((int)$pdo->query('SELECT COUNT(*) FROM checklist_items WHERE order_id='.(int)$o['id'])->fetchColumn() === 0) {
                $doneUpTo = ['recebido'=>8,'diagnostico'=>20,'aguardando_peca'=>26,'em_servico'=>38,'pronto'=>50,'entregue'=>50,'cancelado'=>5][$o['stage']] ?? 10;
                $n = 0;
                foreach ($cats as $cat=>$items) foreach ($items as $item) { $n++; $chk->execute([$o['id'],$cat,$item,$n<=$doneUpTo?'ok':'pendente',null]); }
            }
            if ($o['stage'] === 'entregue') $war->execute([$o['id'],'GAR-'.strtoupper(substr(hash('sha256',$o['code']),0,8)),6,'Peças e mão de obra do serviço executado (demonstração fictícia).',
                (new \DateTimeImmutable('today'))->modify('+6 months')->format('Y-m-d')]);
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn() === 0) {
            $delivered = $pdo->query("SELECT id,mechanic_id,customer_id FROM orders WHERE stage='entregue' LIMIT 6")->fetchAll();
            $stars = [5,5,4,5,4,5]; $comments = ['Entregou no prazo e mostrou as peças velhas.','Foto de cada etapa, confiança total.','Bom serviço, só demorou a peça.','Moto voltou outra.','Preço fechado antes, sem surpresa.','Atendimento nota dez.'];
            $st = $pdo->prepare('INSERT OR IGNORE INTO reviews(order_id,mechanic_id,customer_id,stars,comment) VALUES(?,?,?,?,?)');
            foreach ($delivered as $i=>$o) $st->execute([$o['id'],$o['mechanic_id'],$o['customer_id'],$stars[$i]??5,$comments[$i]??'']);
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM club_points')->fetchColumn() === 0) {
            $demo = $pdo->query("SELECT customer_id FROM orders WHERE code='TORQUE-DEMO2026'")->fetchColumn();
            if ($demo) $pdo->prepare('INSERT INTO club_points(customer_id,points,reason) VALUES(?,350,?)')->execute([$demo,'Bônus de boas-vindas do Clube']);
        }
    }

    private static function seedEvents(PDO $pdo): void
    {
        $ev = $pdo->prepare('INSERT INTO order_events(order_id,title,note,photo,author,created_at) VALUES(?,?,?,?,?,?)');
        $orders = $pdo->query('SELECT o.id,o.code,o.stage,v.zone,m.name mechanic FROM orders o JOIN vehicles v ON v.id=o.vehicle_id LEFT JOIN mechanics m ON m.id=o.mechanic_id')->fetchAll();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('America/Recife'));
        foreach ($orders as $o) {
            $photo = $o['zone'] === 'moto' ? '/assets/img/moto.webp' : '/assets/img/carro.webp';
            $author = $o['mechanic'] ?? 'Oficina';
            $ev->execute([$o['id'],'Veículo recebido e fotografado','Check-in com foto, km registrado e itens pessoais conferidos com o cliente.',$photo,$author,$now->modify('-2 days')->format('Y-m-d H:i:s')]);
            if (!in_array($o['stage'], ['recebido'], true))
                $ev->execute([$o['id'],'Diagnóstico registrado','Medições e fotos do defeito anexadas à ordem para aprovação.',$photo,$author,$now->modify('-1 day')->format('Y-m-d H:i:s')]);
            if (in_array($o['stage'], ['em_servico','pronto','entregue'], true))
                $ev->execute([$o['id'],'Serviço em execução','Peças novas conferidas na bancada antes da montagem.',$photo,$author,$now->modify('-5 hours')->format('Y-m-d H:i:s')]);
            if (in_array($o['stage'], ['pronto','entregue'], true))
                $ev->execute([$o['id'],'Teste final aprovado','Volta de teste, torque conferido e peças velhas separadas para o cliente ver.',$photo,$author,$now->modify('-1 hour')->format('Y-m-d H:i:s')]);
        }
    }

    private static function seed(PDO $pdo): void
    {
        $mech = [
            ['Rafael Costa','Mecânico chefe — carros','carro','revisao,freios,suspensao,injecao,ar-condicionado,alinhamento','carro.webp'],
            ['Camila Duarte','Diagnóstico e injeção — carros','carro','injecao,revisao,eletrica,ar-condicionado','carro.webp'],
            ['Diego Santos','Mecânico de motos','moto','revisao-moto,injecao-moto,freios-moto,relacao,eletrica-moto','moto.webp'],
            ['Marcos Vieira','Mestre de oficina — carro e moto','ambos','revisao,freios,suspensao,injecao,revisao-moto,freios-moto,relacao','equipe.webp'],
        ];
        $st = $pdo->prepare('INSERT INTO mechanics(name,role,zone,skills,photo) VALUES(?,?,?,?,?)');
        foreach ($mech as $m) $st->execute($m);
        $services = [
            ['carro','Revisão completa','revisao-carro','Óleo, filtros, fluidos, correias e inspeção de 40 itens com relatório fotográfico.',120,'revisao'],
            ['carro','Freios','freios-carro','Pastilhas, discos, fluido e teste de frenagem com medição registrada.',90,'freios'],
            ['carro','Suspensão e direção','suspensao-carro','Amortecedores, buchas, pivôs e caixa de direção com diagnóstico no elevador.',150,'suspensao'],
            ['carro','Injeção e diagnóstico eletrônico','injecao-carro','Scanner profissional, sensores, bicos e correção de falhas com prova antes/depois.',90,'injecao'],
            ['carro','Ar-condicionado','ar-carro','Carga de gás, higienização, detecção de vazamento e troca de filtro de cabine.',60,'ar-condicionado'],
            ['carro','Alinhamento e balanceamento','alinhamento-carro','Geometria computadorizada e balanceamento das quatro rodas.',60,'alinhamento'],
            ['moto','Revisão de moto','revisao-moto','Óleo, filtros, vela, cabos, freios e inspeção completa para rodar tranquilo.',90,'revisao-moto'],
            ['moto','Injeção eletrônica de moto','injecao-moto','Diagnóstico de sensores, corpo de borboleta e limpeza de bico injetor.',90,'injecao-moto'],
            ['moto','Freios de moto','freios-moto','Pastilhas, disco, fluido e sangria com teste de pista interno.',60,'freios-moto'],
            ['moto','Kit relação','relacao-moto','Corrente, coroa e pinhão com alinhamento e lubrificação na medida.',60,'relacao'],
            ['moto','Elétrica de moto','eletrica-moto','Bateria, estator, regulador, chicote e iluminação diagnosticados item a item.',90,'eletrica-moto'],
            ['moto','Suspensão de moto','suspensao-moto','Retentores, óleo de bengala e regulagem para o seu peso e uso.',120,'revisao-moto'],
        ];
        $st = $pdo->prepare('INSERT INTO services(zone,name,slug,description,duration_minutes,specialty) VALUES(?,?,?,?,?,?)');
        foreach ($services as $s) $st->execute($s);
        $parts = [
            ['FLT-001','Filtro de óleo — carros','carro',18,6,3200],['PAS-014','Pastilha de freio dianteira','carro',3,6,14500],
            ['AMT-220','Amortecedor dianteiro (par)','carro',2,2,62000],['BAT-060','Bateria 60Ah','carro',5,3,48000],
            ['VEL-009','Jogo de velas iridium','carro',9,4,26000],['COR-520','Kit relação 520 — motos','moto',4,4,39000],
            ['PAS-M07','Pastilha de freio — moto','moto',1,6,8500],['OLE-M10','Óleo 10W40 moto 1L','moto',24,12,5200],
            ['BAT-M12','Bateria de moto 12V','moto',2,3,31000],['RET-041','Retentor de bengala (par)','moto',7,4,6800],
            ['FLA-100','Fluido de freio DOT4','ambos',11,6,4200],['LMP-H4','Lâmpada H4','ambos',0,8,3500],
        ];
        $st = $pdo->prepare('INSERT INTO parts(sku,name,zone,stock,min_stock,cost_cents) VALUES(?,?,?,?,?,?)');
        foreach ($parts as $p) $st->execute($p);

        $today = new \DateTimeImmutable('now', new \DateTimeZone('America/Recife'));
        $cust = $pdo->prepare('INSERT INTO customers(name,phone,email) VALUES(?,?,?)');
        $veh = $pdo->prepare('INSERT INTO vehicles(customer_id,zone,brand,model,year,plate,km) VALUES(?,?,?,?,?,?,?)');
        $ord = $pdo->prepare('INSERT INTO orders(code,customer_id,vehicle_id,service_id,mechanic_id,stage,budget_cents,budget_approved,diagnosis,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $item = $pdo->prepare('INSERT INTO order_items(order_id,description,qty,amount_cents) VALUES(?,?,?,?)');
        $pay = $pdo->prepare('INSERT INTO payments(order_id,amount_cents,method,paid_at,note) VALUES(?,?,?,?,?)');
        // Demo principal
        $cust->execute(['Cliente Demonstração','81999990001','demo@torque.local']); $c1 = (int)$pdo->lastInsertId();
        $veh->execute([$c1,'moto','Honda','CB 500F',2022,'DEM0A26',28400]); $v1 = (int)$pdo->lastInsertId();
        $ord->execute(['TORQUE-DEMO2026',$c1,$v1,7,3,'em_servico',68500,1,'Revisão completa aprovada. Relação com desgaste no limite e pastilha traseira no fim da vida útil.',$today->modify('-2 days')->format('Y-m-d H:i:s')]); $o1 = (int)$pdo->lastInsertId();
        foreach ([['Revisão completa + óleo e filtros',1,32000],['Kit relação 520',1,28500],['Pastilha de freio traseira',1,8000]] as $i) $item->execute([$o1,...$i]);
        $pay->execute([$o1,30000,'Pix',$today->modify('-1 day')->format('Y-m-d'),'Sinal de entrada']);
        $demo = [
            ['Ana Beatriz','81988880002','carro','Toyota','Corolla',2020,'ABC1D23',71200,2,1,'diagnostico',0,0],
            ['Carlos Eduardo','81988880003','carro','Volkswagen','Gol',2018,'XYZ9K87',118500,3,4,'aguardando_peca',124000,1],
            ['Juliana Ferreira','81988880004','moto','Yamaha','MT-03',2021,'MOT3A03',19300,8,3,'pronto',54000,1],
            ['Roberto Alves','81988880005','carro','Chevrolet','Onix',2019,'ONX2B19',96400,4,2,'recebido',0,0],
            ['Fernanda Lima','81988880006','moto','Honda','PCX 160',2023,'PCX1C60',8200,9,3,'entregue',26500,1],
        ];
        foreach ($demo as $i => $d) {
            $cust->execute([$d[0],$d[1],'cliente'.($i+2).'@demo.local']); $cid = (int)$pdo->lastInsertId();
            $veh->execute([$cid,$d[2],$d[3],$d[4],$d[5],$d[6],$d[7]]); $vid = (int)$pdo->lastInsertId();
            $ord->execute(['OS-'.(1042+$i),$cid,$vid,$d[8],$d[9],$d[10],$d[11],$d[12],'Registro demonstrativo fictício.',$today->modify('-'.($i+1).' days')->format('Y-m-d H:i:s')]);
            $oid = (int)$pdo->lastInsertId();
            if ($d[11] > 0) { $item->execute([$oid,'Serviço e peças conforme orçamento aprovado',1,$d[11]]); $pay->execute([$oid,intdiv($d[11],2),'Cartão',$today->modify('-'.($i+1).' days')->format('Y-m-d'),'Entrada']); }
            if ($d[10] === 'entregue') $pay->execute([$oid,$d[11]-intdiv($d[11],2),'Pix',$today->format('Y-m-d'),'Saldo na entrega']);
        }
        // Agendamentos próximos (dias úteis)
        $appt = $pdo->prepare('INSERT INTO appointments(code,customer_id,vehicle_id,service_id,mechanic_id,date,start_time,end_time,status) VALUES(?,?,?,?,?,?,?,?,?)');
        $made = 0; $day = $today->modify('+1 day');
        while ($made < 6) {
            if ((int)$day->format('N') <= 6) {
                $appt->execute(['AG-'.strtoupper(bin2hex(random_bytes(3))),$c1,$v1,7,3,$day->format('Y-m-d'),'09:00','10:30','confirmado']);
                $made++;
            }
            $day = $day->modify('+1 day');
        }
        // Histórico entregue (gráfico de recebidos por mês)
        for ($i = 1; $i <= 5; $i++) {
            $when = $today->modify("-$i months");
            $cust->execute(['Cliente Histórico ' . $i, '8196666000' . $i, null]); $hcid = (int)$pdo->lastInsertId();
            $veh->execute([$hcid, $i % 2 ? 'carro' : 'moto', $i % 2 ? 'Fiat' : 'Honda', $i % 2 ? 'Argo' : 'Titan 160', 2020, null, 50000]); $hvid = (int)$pdo->lastInsertId();
            $amount = 72000 + $i * 14500;
            $ord->execute(['OS-HIST' . $i, $hcid, $hvid, $i % 2 ? 1 : 7, $i % 2 ? 1 : 3, 'entregue', $amount, 1, 'Serviço demonstrativo entregue.', $when->format('Y-m-d H:i:s')]);
            $pay->execute([(int)$pdo->lastInsertId(), $amount, 'Pix', $when->format('Y-m-d'), 'Pago na entrega']);
        }
        $exp = $pdo->prepare('INSERT INTO expenses(description,category,amount_cents,paid_at) VALUES(?,?,?,?)');
        foreach ([['Aluguel do galpão','Estrutura',180000,$today->modify('-5 days')],['Energia elétrica','Estrutura',68400,$today->modify('-3 days')],['Compra de peças — fornecedor','Peças',95000,$today->modify('-2 days')],['Internet e telefone','Administrativo',18900,$today->modify('-1 day')]] as $e)
            $exp->execute([$e[0],$e[1],$e[2],$e[3]->format('Y-m-d')]);
        $pdo->prepare('INSERT INTO contact_messages(name,email,phone,message) VALUES(?,?,?,?)')
            ->execute(['Visitante Demonstração','visitante@demo.local','81977770000','Mensagem fictícia de demonstração: vocês fazem revisão de moto no sábado?']);
    }
}
