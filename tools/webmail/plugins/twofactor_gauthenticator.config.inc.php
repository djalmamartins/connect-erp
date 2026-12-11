<?php

/*
 * Verificação em duas etapas do webmail da Connect (ADR 0720), plugin twofactor_gauthenticator.
 * O instalar.sh copia este arquivo para plugins/twofactor_gauthenticator/config.inc.php.
 * DESLIGADO desde 10/12/2026 (ADR 0820): o plugin não está em $config['plugins']. Este arquivo só vale se religar.
 *
 * - Obrigatória para todos: no primeiro acesso a pessoa cadastra o app autenticador (Google
 *   Authenticator, Microsoft Authenticator, 1Password...) antes de abrir a caixa.
 * - Sem lista de IPs liberados: o modelo do plugin libera redes 192.168.x, aqui nenhuma.
 * - O segredo fica cifrado nas preferências com a des_key do config principal.
 * - Sem "lembrar este aparelho": o código é pedido em todo login.
 */

$rcmail_config['force_enrollment_users'] = true;
$rcmail_config['force_enrollment_users_list'] = [];
$rcmail_config['whitelist'] = [];
$rcmail_config['allow_save_device_30days'] = false;
$rcmail_config['twofactor_formfield_as_password'] = true;
$rcmail_config['users_allowed_2FA'] = null;
$rcmail_config['enable_fail_logs'] = true;
$rcmail_config['twofactor_pref_encrypt'] = true;
$rcmail_config['twofactor_lockout_delays'] = [1, 2, 5, 20, 60, 300, 600];
$rcmail_config['twofactor_lockout'] = 900;
$rcmail_config['twofactor_trusted_proxies'] = [];
