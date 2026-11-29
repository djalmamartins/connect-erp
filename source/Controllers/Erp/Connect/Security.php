<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Services\TwoFactorService;
use Source\Services\TwoFactorNotice;
use Source\Support\Access;
use Source\Support\Audit;
use Source\Support\Avatar;
use Source\Support\SecretBox;
use Source\Support\Upload;

/**
 * Minha conta e segurança dentro do ERP: o usuário troca a própria foto do perfil (ADR 0699) e ativa,
 * desativa e renova os códigos de recuperação do próprio 2FA sem depender do Studio (que exige studio.access).
 *
 * Mesmas regras de Studio\TwoFactor::manage: ações sobre um 2FA ativo pedem o código
 * atual (reautenticação), 2FA obrigatório não pode ser desativado, limite de tentativas
 * e CSRF. Formulários comuns com POST/redirect/GET (o ERP não usa jQuery).
 */
final class Security extends Controller
{
    private const CODES_KEY = 'auth2faRecoveryCodes';

    /**
     * O Router passa a instância do roteador ao construtor; Controller::__construct espera o
     * caminho das views (?string). Sem este construtor a página /seguranca dava erro 500.
     */
    public function __construct()
    {
        parent::__construct();
    }

    /** GET /seguranca */
    public function show(): void
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return;
        }
        $panel = new Panel();
        if (!Access::can('erp.access', $user)) {
            $panel->routeError(403);
            return;
        }
        $twoFactor = new TwoFactorService();
        $session = new Session();
        $enabled = $twoFactor->isEnabled((int)$user->id);
        $setup = null;
        if (!$enabled && SecretBox::isConfigured()) {
            $secret = $twoFactor->pendingSecret((int)$user->id) ?? $twoFactor->beginSetup((int)$user->id);
            $setup = ['secret' => $secret, 'uri' => $twoFactor->provisioningUri((int)$user->id, $secret, (string)$user->email)];
            $setup['qr'] = \Source\Support\QrCode::svg($setup['uri'], 196, 'QR code para o aplicativo autenticador');
        }
        $codes = [];
        if ($session->has(self::CODES_KEY)) {
            $codes = array_map('strval', (array)$session->{self::CODES_KEY});
            $session->unset(self::CODES_KEY);
        }
        header('Cache-Control: no-store, private');
        $panel->render('pages/auth/security', $user, 'Segurança da conta', [
            'photo' => Avatar::url((int)$user->id),
            'twoFactorEnabled' => $enabled,
            'twoFactorConfigured' => SecretBox::isConfigured(),
            'twoFactorEnforced' => TwoFactorService::isEnforced(),
            'twoFactorSetup' => $setup,
            'recoveryCodes' => $codes,
            'recoveryRemaining' => $enabled ? $twoFactor->remainingRecoveryCodes((int)$user->id) : 0,
        ]);
    }

    /** POST /seguranca — action: confirm (ativar), recovery (novos códigos) ou disable. */
    public function update(?array $data): void
    {
        $user = Auth::user();
        if ($user === null || !Access::can('erp.access', $user)) {
            redirect(erp_url('/login'));
            return;
        }
        $back = erp_url('/seguranca');
        if (!csrf_verify($data ?? [])) {
            $this->message->error('Sessão expirada. Atualize a página e tente novamente.')->flash();
            redirect($back);
            return;
        }
        $action = (string)($data['action'] ?? '');
        if ($action === 'photo' || $action === 'photo_remove') {
            $this->photo($user, $action === 'photo_remove');
            redirect($back . '#foto');
            return;
        }
        if (request_limit('erp_2fa_manage', 10, 300)) {
            $this->message->warning('Muitas tentativas. Aguarde alguns minutos.')->flash();
            redirect($back);
            return;
        }
        $twoFactor = new TwoFactorService();
        $session = new Session();
        $userId = (int)$user->id;
        $code = preg_replace('/\s+/', '', (string)($data['code'] ?? '')) ?? '';
        $enabled = $twoFactor->isEnabled($userId);

        if ($action === 'confirm' && !$enabled) {
            $codes = $twoFactor->confirm($userId, $code);
            if ($codes === null) {
                $this->message->error('Código de verificação inválido.')->flash();
            } else {
                $session->set(self::CODES_KEY, $codes);
                $this->message->success('Verificação em duas etapas ativada.')->flash();
                (new TwoFactorNotice())->send($user, TwoFactorNotice::ENABLED);
            }
            redirect($back);
            return;
        }
        if ($enabled && in_array($action, ['recovery', 'disable'], true)) {
            if (!$twoFactor->verify($userId, $code)) {
                $this->message->error('Código de verificação inválido.')->flash();
                redirect($back);
                return;
            }
            if ($action === 'disable') {
                if (TwoFactorService::isEnforced()) {
                    $this->message->warning('A verificação em duas etapas é obrigatória e não pode ser desativada.')->flash();
                } else {
                    $twoFactor->disable($userId, $userId);
                    (new TwoFactorNotice())->send($user, TwoFactorNotice::DISABLED);
                    $this->message->success('Verificação em duas etapas desativada.')->flash();
                }
                redirect($back);
                return;
            }
            $session->set(self::CODES_KEY, $twoFactor->regenerateRecoveryCodes($userId));
            $this->message->success('Novos códigos de recuperação gerados. Os anteriores deixaram de valer.')->flash();
            redirect($back);
            return;
        }
        $this->message->warning('Ação não reconhecida.')->flash();
        redirect($back);
    }
    /**
     * Foto do perfil (ADR 0699): a mesma users.photo do Studio, só da própria conta. JPG, PNG ou WebP até 3 MB,
     * regravada pelo envio de imagens de sempre (600 px, sem EXIF). A foto anterior é apagada do disco.
     */
    private function photo(\Source\Models\User $user, bool $remove): void
    {
        if (request_limit('erp_profile_photo', 20, 600)) {
            $this->message->warning('Muitas trocas de foto. Aguarde alguns minutos.')->flash();
            return;
        }
        $old = trim((string)($user->photo ?? ''));
        if ($remove) {
            if ($old === '') {
                $this->message->info('Sua conta já está sem foto.')->flash();
                return;
            }
            $user->photo = '';
        } else {
            $file = is_array($_FILES['photo'] ?? null) ? $_FILES['photo'] : [];
            if (($file['tmp_name'] ?? '') === '' || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $this->message->warning('Escolha uma foto em JPG, PNG ou WebP.')->flash();
                return;
            }
            if ((int)($file['size'] ?? 0) > 3145728) {
                $this->message->warning('A foto deve ter no máximo 3 MB.')->flash();
                return;
            }
            $type = (string)(new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
            if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $this->message->warning('Envie uma foto em JPG, PNG ou WebP.')->flash();
                return;
            }
            $upload = new Upload();
            $path = $upload->image($file, 'profile-' . (int)$user->id . '-' . time(), 600);
            if (!$path) {
                $this->message->warning('Não foi possível ler a foto. Tente outra imagem.')->flash();
                return;
            }
            $user->photo = $path;
        }
        if (!$user->save()) {
            $this->message->error('Não foi possível salvar a foto. Tente de novo.')->flash();
            return;
        }
        if ($old !== '' && $old !== (string)$user->photo && !str_contains($old, '..')) {
            $oldFile = dirname(__DIR__, 4) . '/' . CONF_UPLOAD_DIR . '/' . ltrim($old, '/');
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        Avatar::forget((int)$user->id);
        Audit::record('update', 'users', (int)$user->id, ['photo' => $old !== ''], ['photo' => (string)$user->photo !== '', 'field' => 'photo']);
        $this->message->success($remove ? 'Foto removida. No lugar dela aparecem as suas iniciais.' : 'Foto salva. Ela aparece no ERP, no Studio, no Help Desk e nos apps da equipe.')->flash();
    }
}
