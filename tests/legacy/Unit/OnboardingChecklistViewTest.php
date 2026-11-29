<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\Panel;
use Source\Core\View;
use Source\Models\User;

/** Tela e rotas do checklist de chegada do condomínio (ADR 0013). */
final class OnboardingChecklistViewTest extends TestCase
{
    public function testRoutesRegisterChecklistUnderErpGroup(): void
    {
        $route = new class {
            public array $calls = [];
            public function __call(string $name, array $args): void { $this->calls[] = [$name, ...$args]; }
        };
        require moves_container_path('erp', 'connect') . '/routes.php';

        self::assertContains(['get', '/condominios/{id}/checklist', 'CondominiumChecklist:show'], $route->calls);
        self::assertContains(['post', '/condominios/{id}/checklist/iniciar', 'CondominiumChecklist:start'], $route->calls);
        self::assertContains(['post', '/condominios/{id}/checklist/itens', 'CondominiumChecklist:add'], $route->calls);
        self::assertContains(['post', '/condominios/{id}/checklist/itens/{item}', 'CondominiumChecklist:update'], $route->calls);
        self::assertContains(['post', '/condominios/{id}/checklist/itens/{item}/anexos', 'CondominiumChecklist:attach'], $route->calls);
        self::assertContains(['post', '/condominios/{id}/checklist/itens/{item}/anexos/{attachment}/app', 'CondominiumChecklist:share'], $route->calls);
        self::assertContains(['post', '/condominios/{id}/checklist/itens/{item}/anexos/{attachment}/remover', 'CondominiumChecklist:detach'], $route->calls);
        self::assertContains(['post', '/condominios/{id}/checklist/itens/{item}/conversa', 'CondominiumChecklist:comment'], $route->calls);
        self::assertTrue(class_exists(\Source\Controllers\Erp\Connect\CondominiumChecklist::class));
        self::assertTrue(class_exists(\Source\Controllers\Api\V1\CondominiumOnboarding::class));
        self::assertContains(['get', '/checklist/catalogo', 'OnboardingCatalog:index'], $route->calls);
        self::assertContains(['post', '/checklist/catalogo', 'OnboardingCatalog:create'], $route->calls);
        self::assertContains(['post', '/checklist/catalogo/{id}', 'OnboardingCatalog:update'], $route->calls);
        self::assertTrue(class_exists(\Source\Controllers\Api\V1\OnboardingTemplates::class));
    }

    public function testCatalogPageListsAndEditsWithEscaping(): void
    {
        $user = new User();
        $user->id = 1;
        $user->first_name = 'Ana';
        $user->last_name = 'Teste';
        $template = ['id' => 5, 'code' => 'avcb', 'category' => 'seguranca', 'title' => 'AVCB <i>x</i>', 'description' => null,
            'default_due_days' => 90, 'renewal_months' => null, 'position' => 10, 'active' => true, 'usage_count' => 3];
        $view = new View(moves_container_path('erp', 'connect') . '/');
        $html = $view->render('pages/checklist/catalog', (new Panel())->layoutData($user, 'AP-004', [
            'templates' => [$template], 'editing' => $template, 'creating' => false], 'Catálogo'));

        self::assertStringContainsString('AVCB &lt;i&gt;x&lt;/i&gt;', $html);
        self::assertStringContainsString('Não vence', $html);
        self::assertStringContainsString('/erp/checklist/catalogo/5', $html);
        self::assertStringContainsString('Usado em 3 condomínio(s)', $html);
        self::assertStringNotContainsString('name="code"', $html, 'Código não muda depois de criado.');

        $new = $view->render('pages/checklist/catalog', (new Panel())->layoutData($user, 'AP-004', [
            'templates' => [], 'editing' => null, 'creating' => true], 'Catálogo'));
        self::assertStringContainsString('name="code"', $new);
    }

    public function testAlertMessageAndMailTemplate(): void
    {
        $item = ['title' => 'Extintores', 'situation' => 'expired', 'expires_at' => '2026-11-01', 'due_date' => null, 'protocol' => null];
        self::assertSame('Extintores do Aurora venceu em 01/11/2026.', \Source\Services\OnboardingAlerts::message('Aurora', $item));
        $overdue = ['title' => 'AVCB', 'situation' => 'overdue', 'expires_at' => null, 'due_date' => '2026-11-10', 'protocol' => 'CHK-2026-000004'];
        self::assertSame('O prazo do protocolo CHK-2026-000004 (AVCB, Aurora) venceu em 10/11/2026.', \Source\Services\OnboardingAlerts::message('Aurora', $overdue));

        $html = (new \Source\Support\MailTemplate())->render('checklist-alert', ['first_name' => '<b>Ana</b>', 'message' => 'Vence', 'protocol' => 'CHK-2026-000004', 'link' => 'https://erp.connect.lab/x']);
        self::assertStringContainsString('&lt;b&gt;Ana&lt;/b&gt;', $html);
        self::assertStringContainsString('CHK-2026-000004', $html);
    }

    public function testEmptyChecklistOffersStartOnlyToManagers(): void
    {
        $manager = $this->render([], true);
        self::assertStringContainsString('Checklist ainda não iniciado', $manager);
        self::assertStringContainsString('/erp/condominios/4/checklist/iniciar', $manager);
        self::assertStringContainsString("name='csrf'", $manager);

        $viewer = $this->render([], false);
        self::assertStringNotContainsString('/checklist/iniciar', $viewer);
    }

    public function testItemsAreGroupedEscapedAndShowProtocolAndSituation(): void
    {
        $items = [
            $this->item(['id' => 11, 'title' => 'CNPJ <b>x</b>', 'status' => 'action_required', 'situation' => 'overdue', 'protocol' => 'CHK-2026-000011', 'due_date' => '2026-11-01']),
            $this->item(['id' => 12, 'category' => 'seguranca', 'title' => 'Extintores', 'status' => 'regular', 'situation' => 'expiring', 'expires_at' => '2026-11-30', 'renewal_months' => 12]),
        ];
        $html = $this->render($items, true, 11);

        self::assertStringContainsString('CNPJ &lt;b&gt;x&lt;/b&gt;', $html);
        self::assertStringNotContainsString('CNPJ <b>x</b>', $html);
        self::assertStringContainsString('CHK-2026-000011', $html);
        self::assertStringContainsString('Prazo vencido', $html);
        self::assertStringContainsString('Vence em breve', $html);
        self::assertStringContainsString('Segurança e Bombeiros', $html);
        self::assertStringContainsString('id="ficha"', $html, 'Ficha do item selecionado ao lado da tabela.');
        self::assertStringContainsString('/checklist/itens/11/anexos', $html);
        self::assertStringContainsString('/checklist/itens/11/conversa', $html);
        self::assertStringNotContainsString('/checklist/itens/12/anexos', $html, 'Só o item aberto mostra a ficha.');
        self::assertStringContainsString('name="work_date"', $html, 'Dia no Meu Dia do responsável (ADR 0694).');

        $viewer = $this->render($items, false, 11);
        self::assertStringNotContainsString('name="status"', $viewer, 'Quem só visualiza não troca a situação.');
        self::assertStringNotContainsString('/anexos"', $viewer, 'Nem anexa.');
        self::assertStringContainsString('/checklist/itens/11/conversa', $viewer, 'Mas conversa com a equipe.');
    }

    public function testBoardShowsAttachmentAppFlagMyDayAndFilters(): void
    {
        $items = [
            $this->item(['id' => 21, 'title' => 'Convenção', 'status' => 'regular', 'situation' => 'regular', 'responsible' => ['id' => 9, 'name' => 'Ana Teste'],
                'attachments' => [['id' => 3, 'document_id' => 40, 'title' => 'Convenção <registrada>', 'original_name' => 'convencao.pdf', 'mime' => 'application/pdf',
                    'size_bytes' => 2048, 'folder' => 'documentos', 'folder_label' => 'Documentos do condomínio', 'shared_with_residents' => true,
                    'downloadable' => true, 'created_at' => '2026-11-28 10:00:00', 'created_by' => 'Ana Teste']], 'comments_count' => 2]),
            $this->item(['id' => 22, 'title' => 'CNPJ', 'status' => 'action_required', 'situation' => 'action_required', 'due_date' => '2099-12-10',
                'work_date' => '2099-12-07', 'in_my_day' => true, 'responsible' => ['id' => 9, 'name' => 'Ana Teste'],
                'team' => [['id' => 1, 'name' => 'Bruno <Lima>', 'in_my_day' => true]]]),
        ];
        $html = $this->render($items, true, 21, true, [['id' => 1, 'body' => 'Assinado <ok>', 'author' => 'Ana Teste', 'author_id' => 9, 'created_at' => '2026-11-28 09:12:00']]);

        self::assertStringContainsString('Convenção &lt;registrada&gt;', $html);
        self::assertStringContainsString('/api/v1/documents/40/download', $html);
        self::assertStringContainsString('no app do morador', $html);
        self::assertStringContainsString('Tirar do app', $html);
        self::assertStringContainsString('Meu Dia 07/12', $html);
        self::assertStringContainsString('Assinado &lt;ok&gt;', $html);
        self::assertStringContainsString('chk-s-action_required', $html);
        self::assertStringContainsString('?ver=sem-anexo', $html);
        self::assertStringContainsString('1 de 2 com arquivo', $html);

        $filtered = $this->render($items, true, 0, true, [], 'sem-anexo');
        self::assertStringContainsString('>CNPJ<', $filtered);
        self::assertStringNotContainsString('>Convenção<', $filtered, 'Filtro Sem anexo esconde o item com documento.');

        // Equipe do item (ADR 0698): rostos na tabela, fichas para escolher na ficha, "Comigo" inclui quem é da equipe.
        $team = $this->render($items, true, 22, true);
        self::assertStringContainsString('Bruno &lt;Lima&gt; (equipe)', $team);
        self::assertStringContainsString('chk-avatar--lead', $team);
        self::assertStringContainsString('Está no Meu Dia de Ana Teste e Bruno &lt;Lima&gt;', $team);
        self::assertMatchesRegularExpression('/name="team_user_ids\[\]" value="9"(?! checked)/', $team, 'Responsável não vem marcado na equipe.');
        $mine = $this->render($items, true, 0, true, [], 'comigo');
        self::assertStringContainsString('>CNPJ<', $mine, 'Comigo mostra o item em que a pessoa está na equipe.');
        self::assertStringNotContainsString('>Convenção<', $mine);

        $noDocs = $this->render($items, true, 22, false);
        self::assertStringNotContainsString('/anexos"', $noDocs, 'Sem erp.documents.manage não aparece o envio.');
    }

    private function item(array $overrides): array
    {
        return array_merge([
            'id' => 1, 'code' => null, 'custom' => false, 'category' => 'documentacao', 'title' => 'Item', 'description' => null,
            'status' => 'pending', 'situation' => 'pending', 'protocol' => null, 'due_date' => null, 'expires_at' => null,
            'renewal_months' => null, 'notes' => null, 'responsible' => null, 'resolved_at' => null, 'updated_at' => '2026-11-08 10:00:00',
            'work_date' => null, 'in_my_day' => false, 'attachments' => [], 'comments_count' => 0,
        ], $overrides);
    }

    private function render(array $items, bool $canManage, int $editing = 0, ?bool $canAttach = null, array $comments = [], string $filter = 'todos'): string
    {
        $user = new User();
        $user->id = 1;
        $user->first_name = 'Ana';
        $user->last_name = 'Teste';
        $total = count($items);
        $view = new View(moves_container_path('erp', 'connect') . '/');
        return $view->render('pages/condominiums/checklist', (new Panel())->layoutData($user, 'AP-004', [
            'condominium' => ['id' => 4, 'name' => 'Residencial Aurora', 'document' => null, 'status' => 'active'],
            'items' => $items,
            'summary' => ['total' => $total, 'done' => 0, 'open' => 1, 'pending' => 0, 'attention' => 2, 'progress' => 0, 'by_situation' => []],
            'canManage' => $canManage, 'responsibles' => [['id' => 9, 'name' => 'Ana Teste']], 'editing' => $editing,
            'canAttach' => $canAttach ?? $canManage, 'comments' => $comments, 'filter' => $filter, 'userId' => 1,
        ], 'Teste'));
    }
}
