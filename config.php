<?php
declare(strict_types=1);
// Demonstração (padrão desta entrega): TORQUE_DEMO_MODE=1, painel aberto ao
// professor, banco exclusivo de demonstração e chave exclusiva de demo.
// Produção: TORQUE_DEMO_MODE=0 + TORQUE_ADMIN_PASSWORD_HASH +
// TORQUE_APP_KEY (obrigatória, longa e aleatória) + caminho explícito do
// banco de produção (TORQUE_PRODUCTION_DB ou TORQUE_DB), diferente do demo.
$demoMode = getenv('TORQUE_DEMO_MODE') === false ? true
    : filter_var(getenv('TORQUE_DEMO_MODE'), FILTER_VALIDATE_BOOLEAN);
$appKey = getenv('TORQUE_APP_KEY') ?: '';
if (!$demoMode) {
    $knownWeak = ['torque-demo-key-troque-em-producao-2026',
        'torque-demo-only-key-nao-usar-em-producao-2026'];
    if ($appKey === '' || strlen($appKey) < 32 || in_array($appKey, $knownWeak, true)) {
        throw new RuntimeException(
            'Produção exige TORQUE_APP_KEY própria, aleatória e com pelo menos 32 caracteres.');
    }
} elseif ($appKey === '') {
    // Chave exclusiva da demonstração: nunca aceita em produção (acima).
    $appKey = 'torque-demo-only-key-nao-usar-em-producao-2026';
}
return [
    'name' => 'Torque Auto Center',
    'timezone' => 'America/Recife',
    'whatsapp_demo' => '5581999990000',
    'demo_code' => 'TORQUE-DEMO2026',
    'demo_phone' => '81999990001',
    'booking_window_days' => 30,
    'demo_mode' => $demoMode,
    'admin_user' => getenv('TORQUE_ADMIN_USER') ?: 'admin',
    'admin_password_hash' => getenv('TORQUE_ADMIN_PASSWORD_HASH') ?: '',
    'app_key' => $appKey,
    'db_demo' => __DIR__ . '/database/torque-demo.sqlite',
    'db_legacy' => __DIR__ . '/database/torque.sqlite',
    'db_production' => getenv('TORQUE_PRODUCTION_DB') ?: '',
    'base_url' => rtrim(getenv('TORQUE_BASE_URL') ?: 'https://torque-auto-center.ct.ws', '/'),
];
