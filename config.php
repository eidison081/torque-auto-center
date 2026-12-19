<?php
declare(strict_types=1);
// Modo demonstração: TORQUE_DEMO_MODE=1 (padrão desta entrega fictícia) abre o painel
// para o professor. Em produção defina TORQUE_DEMO_MODE=0 e TORQUE_ADMIN_PASSWORD_HASH
// (gerado com password_hash) + TORQUE_APP_KEY longa e aleatória no ambiente do servidor.
return [
    'name' => 'Torque Auto Center',
    'timezone' => 'America/Recife',
    'whatsapp_demo' => '5581999990000',
    'demo_code' => 'TORQUE-DEMO2026',
    'demo_phone' => '81999990001',
    'booking_window_days' => 30,
    'demo_mode' => getenv('TORQUE_DEMO_MODE') === false ? true : filter_var(getenv('TORQUE_DEMO_MODE'), FILTER_VALIDATE_BOOLEAN),
    'admin_user' => getenv('TORQUE_ADMIN_USER') ?: 'admin',
    'admin_password_hash' => getenv('TORQUE_ADMIN_PASSWORD_HASH') ?: '',
    'app_key' => getenv('TORQUE_APP_KEY') ?: 'torque-demo-key-troque-em-producao-2026',
    'base_url' => rtrim(getenv('TORQUE_BASE_URL') ?: 'https://torque-auto-center.ct.ws', '/'),
];
