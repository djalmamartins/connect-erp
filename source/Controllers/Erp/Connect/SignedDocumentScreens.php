<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DomainException;
use InvalidArgumentException;
use Source\Core\Connect;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\Assemblies;
use Source\Services\Erp\ListDocument;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\SignedDocuments;
use Source\Services\Erp\UnitDocuments;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;
use Source\Support\Message;

/**
 * ERP v1 — Documentos assinados (Comunicação › Assembleia, CN-032, ADR 0828).
 *
 * Só o Administrador global entra. Gera a ata ou o edital da assembleia (e, pelo botão no documento da unidade, a certidão
 * de débitos e a declaração de quitação do inquilino) em PDF já assinado com o certificado A1 da
 * Connect e o do condomínio, e mostra os links de quem mais assina (presidente e secretário da mesa, síndico em nome
 * próprio), que assinam pelo gov.br ou com o próprio certificado em /assinar/{token} (AppSignature). Toda ação é POST
 * com CSRF e PRG; os links novos aparecem uma vez só (guardados na sessão até a próxima tela).
 */
final class SignedDocumentScreens extends Controller
{
    public const PAGE_ID = 'CN-032';
    public const ROUTE = '/comunicacao/documentos-assinados';
    private const LINKS_KEY = 'erp_signed_document_links';

    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    /** GET /comunicacao/documentos-assinados (?tipo=assembly_minutes|assembly_notice&assembleia=ID abre o formulário) */
    public function index(): void
    {
        $user = $this->guard();
        if ($user === null) {
            return;
        }
        $session = new Session();
        $links = $session->has(self::LINKS_KEY) ? (json_decode((string)$session->{self::LINKS_KEY}, true) ?: []) : [];
        $session->unset(self::LINKS_KEY);
        $condo = CondominiumContext::id();
        $form = self::form($_GET);
        $data = ['signedCondo' => $condo, 'signedDocuments' => [], 'signedAssemblies' => [], 'signedLinks' => $links, 'signedError' => null,
            'signedForm' => $form, 'signedUnitDocument' => null, 'flash' => $session->flash()];
        if (!Connect::databaseDisabled()) {
            try {
                $service = new SignedDocuments();
                $data['signedDocuments'] = $service->list($user, $condo);
                if ($form['document_id'] !== null) {
                    try {
                        $data['signedUnitDocument'] = (new UnitDocuments())->find($user, $form['document_id']);
                    } catch (RegistryNotFound) {
                        $data['signedError'] = 'Documento da unidade não encontrado no seu escopo.';
                    }
                }
                $data['signedAssemblies'] = array_values(array_filter((new Assemblies())->list($user, $condo)['data'],
                    static fn (array $a): bool => $a['status'] !== 'cancelled'));
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'signed_document_screen_failed']);
                $data['signedError'] = 'Não foi possível carregar os documentos assinados agora. Tente de novo em instantes.';
            }
        }
        self::headers();
        echo $this->view->render('pages/signed-documents/index', (new Panel())->layoutData($user, self::PAGE_ID, $data));
    }

    /** POST /comunicacao/documentos-assinados (tipo, assembleia ou documento da unidade, papel[], nome[]) */
    public function store(array $data): void
    {
        $this->post($data, function (SignedDocuments $service, User $user) use ($data): string {
            $roles = is_array($data['papel'] ?? null) ? array_values($data['papel']) : [];
            $names = is_array($data['nome'] ?? null) ? array_values($data['nome']) : [];
            $people = [];
            foreach ($roles as $i => $role) {
                $people[] = ['role' => $role, 'name' => $names[$i] ?? ''];
            }
            $kind = (string)($data['tipo'] ?? '');
            $source = in_array($kind, SignedDocuments::UNIT_KINDS, true) ? ($data['documento'] ?? 0) : ($data['assembleia'] ?? 0);
            $result = $service->create($user, $kind, (int)$source, $people);
            $links = [];
            foreach ($result['document']['signers'] as $signer) {
                if (isset($result['links'][$signer['id']])) {
                    $links[] = ['role' => $signer['role'], 'name' => $signer['name'], 'link' => SignedDocuments::link($result['links'][$signer['id']]),
                        'title' => $result['document']['title'], 'condominium' => $result['document']['condominium_name']];
                }
            }
            (new Session())->set(self::LINKS_KEY, (string)json_encode($links));
            return $links === [] ? 'Documento gerado e assinado pela Connect e pelo condomínio.'
                : 'Documento assinado pela Connect e pelo condomínio. Mande o link para cada pessoa que falta assinar.';
        });
    }

    /** GET /comunicacao/documentos-assinados/{id}/pdf[?versao=N] */
    public function pdf(array $data): void
    {
        $user = $this->guard();
        if ($user === null) {
            return;
        }
        $version = filter_var($_GET['versao'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            $pdf = (new SignedDocuments())->download($user, (int)($data['id'] ?? 0), $version === false ? null : (int)$version);
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            http_response_code(404);
            echo 'Documento não encontrado.';
            return;
        } catch (DomainException $error) {
            (new Message())->warning($error->getMessage())->flash();
            redirect(erp_url(self::ROUTE));
            return;
        }
        ListDocument::send('pdf', $pdf['content'], $pdf['filename']);
    }

    /** POST /comunicacao/documentos-assinados/pessoa/{id}/link — link novo para quem ainda não assinou. */
    public function renewLink(array $data): void
    {
        $this->post($data, function (SignedDocuments $service, User $user) use ($data): string {
            $token = $service->renewLink($user, (int)($data['id'] ?? 0));
            (new Session())->set(self::LINKS_KEY, (string)json_encode([['role' => (string)($data['papel'] ?? ''), 'name' => (string)($data['nome'] ?? ''),
                'link' => SignedDocuments::link($token), 'title' => (string)($data['titulo'] ?? ''), 'condominium' => (string)($data['condominio'] ?? '')]]));
            return 'Link novo criado. O link anterior deixou de valer.';
        });
    }

    /** POST /comunicacao/documentos-assinados/{id}/cancelar (motivo) */
    public function cancel(array $data): void
    {
        $this->post($data, function (SignedDocuments $service, User $user) use ($data): string {
            $service->cancel($user, (int)($data['id'] ?? 0), $data['motivo'] ?? '');
            return 'Documento cancelado. Os links que faltavam deixaram de valer; as versões assinadas continuam guardadas.';
        });
    }

    /**
     * Formulário aberto pela URL (regra pura): ?tipo=assembly_minutes|assembly_notice&assembleia=ID, ou
     * ?tipo=debt_certificate|tenant_quittance&documento=ID (botão Assinar digitalmente no documento da unidade).
     * Papel sugerido com o nome em branco não conta: só assina quem tiver o nome preenchido.
     */
    public static function form(array $query): array
    {
        $id = static function (mixed $v): ?int {
            $v = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            return $v === false || $v === null ? null : (int)$v;
        };
        $kind = (string)($query['tipo'] ?? '');
        $kind = isset(SignedDocuments::KINDS[$kind]) ? $kind : 'assembly_minutes';
        $unit = in_array($kind, SignedDocuments::UNIT_KINDS, true);
        $document = $unit ? $id($query['documento'] ?? null) : null;
        if ($unit && $document === null) {
            $kind = 'assembly_minutes';
            $unit = false;
        }
        return ['kind' => $kind, 'assembly_id' => $unit ? null : $id($query['assembleia'] ?? null), 'document_id' => $document,
            'people' => match (true) {
                $kind === 'assembly_minutes' => [['Presidente da mesa', ''], ['Secretário(a) da mesa', ''], ['', '']],
                $unit => [['Síndico(a)', ''], ['', '']],
                default => [['Síndico(a)', ''], ['', ''], ['', '']],
            }];
    }

    /** Texto pronto para mandar o link pelo WhatsApp (regra pura). */
    public static function whatsappText(array $link): string
    {
        return 'Olá, ' . $link['name'] . '. A Connect Condomínios pede a sua assinatura digital como ' . mb_strtolower((string)$link['role'])
            . ' em "' . $link['title'] . '" (' . $link['condominium'] . '). Abra o link, baixe o PDF, assine pelo gov.br ou com o seu certificado e envie de volta: '
            . $link['link'];
    }

    /** @param callable(SignedDocuments, User): string $action */
    private function post(array $data, callable $action): void
    {
        $back = erp_url(self::ROUTE);
        $user = $this->guard();
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente de novo.')->flash();
            redirect($back);
            return;
        }
        try {
            (new Message())->success($action(new SignedDocuments(), $user))->flash();
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            (new Message())->warning('Documento ou assembleia não encontrado.')->flash();
        } catch (InvalidArgumentException | DomainException $error) {
            (new Message())->warning($error->getMessage())->flash();
            if (isset($data['tipo'], $data['documento'])) {
                $back .= '?' . http_build_query(['tipo' => (string)$data['tipo'], 'documento' => (int)$data['documento']]) . '#gerar';
            } elseif (isset($data['tipo'], $data['assembleia'])) {
                $back .= '?' . http_build_query(['tipo' => (string)$data['tipo'], 'assembleia' => (int)$data['assembleia']]) . '#gerar';
            }
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'signed_document_action_failed']);
            (new Message())->error('Não foi possível concluir agora. Tente de novo em instantes.')->flash();
        }
        redirect($back);
    }

    private static function headers(): void
    {
        header('Cache-Control: no-store, private');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
    }

    private function guard(): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (Connect::databaseDisabled() || !(new SignedDocuments())->allowed($user)) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => 'Atas e editais assinados com certificado digital são só para o Administrador global da Connect.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }
}
