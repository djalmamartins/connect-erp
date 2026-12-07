<?php

declare(strict_types=1);

namespace Source\Services\Erp\Registry;

/**
 * Definições dos cadastros do ERP (grupo Cadastros e, desde o ADR 0015, as áreas e o
 * patrimônio do grupo Condomínios).
 *
 * Um único motor (RegistryService + RegistryValidator + controllers Registry) atende
 * todos os cadastros: cada entrada abaixo descreve tabela, rota, recurso da API,
 * permissões, escopo por condomínio e campos. Campos e regras são PROPOSTOS
 * (docs/specs/pages/ap-0xx-*.md seguem PENDENTES de confirmação) e estão registrados
 * em docs/Organic Code/decisions/0014-registry-engine.md.
 *
 * Escopo (ADR-002, unidade de segregação = condominium_id):
 *  - required: todo registro pertence a um condomínio; só aparece para quem tem acesso a ele.
 *  - optional: condomínio opcional; sem condomínio vale para todos (ex.: contatos úteis).
 *  - none: cadastro da administradora Connect, usado por todos os condomínios
 *    (fornecedores, advogados); controlado apenas pela permissão.
 *
 * Tipos de campo: condominium, unit (FK erp_units do mesmo condomínio), text, longtext, cpf,
 * cnpj, document (CPF ou CNPJ), id_document (CPF ou RG/outro), email, phone, date,
 * money (centavos), percent, decimal (scale/min/max_value), bool, select, plate, oab,
 * ref (registro de outro cadastro: 'ref' => slug, 'ref_where' => filtros, 'ref_label' => colunas;
 * ADR 0020 — quem é apontado não pode ser excluído enquanto houver registro ativo apontando).
 *
 * 'group' (padrão cadastros) é o grupo do catálogo; Unidades fica em condominios (ADR 0017).
 * 'base_where' + 'fixed' (ADR 0024): visão filtrada de outra tabela, que grava sempre os valores fixos.
 * 'closing_lock' => campo da competência (ADR 0031): competência fechada trava gravação e exclusão.
 * 'origin_lock' => ['fields', 'columns', 'message'] (ADR 0033/0039): registro gerado por outro módulo
 *   (algum dos fields preenchido) não troca as colunas listadas nem é excluído; muda-se pela origem.
 * 'unique' aceita 'nullable' => [campos]: vazio conta como valor na comparação.
 * 'attachment' => campo (ADR 0050): ID de um arquivo do Disco Virtual do mesmo condomínio.
 * ADR 0152: 'ref_where' aceita lista de valores (IN); 'ref_empty' => [text, route] explica a lista vazia;
 *   'month' => true num texto AAAA-MM mostra o seletor de mês e aceita 11/2026 ou nov/2026.
 * 'only_if' => [campo => valor] no campo (ADR 0149): preenchido só quando o outro campo tem o valor; o
 *   formulário esconde o campo nos outros casos e o validador recusa ('only_if_message').
 * ADR 0688: 'hide_if' => campo bool: o formulário esconde o campo (e deixa de exigi-lo) com a caixa marcada.
 *   'inherit' => ['when' => bool, 'from' => campo ref, 'fields' => [...]] no cadastro: com a caixa marcada, os
 *   campos são copiados do registro apontado (do mesmo cadastro e do mesmo condomínio), não do formulário.
 *   'unique' aceita 'unless' => campo bool: com a caixa marcada não compara, e os registros marcados não contam.
 */
final class Definitions
{
    private const STATUS = ['active' => 'Ativo', 'inactive' => 'Inativo'];
    /** Como a conta é paga (ADR 0706). */
    public const PAYMENT_METHODS = ['boleto' => 'Boleto', 'debito_automatico' => 'Débito automático', 'pix' => 'Pix', 'guia' => 'Guia de imposto', 'transferencia' => 'Transferência'];

    /**
     * Lançamento gerado por fatura (ADR 0033) ou ligado a acordo (ADR 0039, conta renegociada ou
     * parcela): só a baixa (pago em, conta bancária), o documento e as notas mudam aqui.
     */
    public const INVOICE_LOCK = [
        'fields' => ['invoice_item_id', 'agreement_id', 'extra_charge_id'],
        'columns' => ['condominium_id', 'nature', 'chart_account_id', 'amount_cents', 'competence', 'due_on', 'unit_id', 'status', 'description'],
        'message' => 'Lançamento gerado por fatura, acordo, cobrança extra ou multa: altere ou cancele pela origem.',
    ];

    /**
     * 'receipt_lock' (ADR 0057): conta coberta por recibo válido (AP-040) não muda a baixa, o valor, a
     * unidade nem a situação, e não é excluída. Cancela-se o recibo antes.
     */
    public const RECEIPT_LOCK = [
        'columns' => ['paid_on', 'amount_cents', 'bank_account_id', 'unit_id', 'status'],
        'message' => 'Esta conta tem recibo válido. Cancele o recibo antes de estornar ou alterar a baixa.',
    ];

    /** O registro foi gerado por outro módulo (algum campo de origem preenchido)? */
    public static function lockedByOrigin(array $definition, array $row): bool
    {
        foreach ($definition['origin_lock']['fields'] ?? [] as $field) {
            if (($row[$field] ?? null) !== null) {
                return true;
            }
        }
        return false;
    }

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $cache = null;

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::$cache ??= self::build();
    }

    /** @return array<string, mixed>|null */
    public static function get(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    /** @return array<string, mixed>|null */
    public static function byApi(string $resource): ?array
    {
        foreach (self::all() as $definition) {
            if ($definition['api'] === $resource) {
                return $definition;
            }
        }
        return null;
    }

    /** @return array<string, string> página do catálogo => permissão de leitura */
    public static function pagePermissions(): array
    {
        $map = [];
        foreach (self::all() as $definition) {
            $map[$definition['page']] = $definition['permission'] . '.view';
        }
        return $map;
    }

    /** @return array<string, array<string, mixed>> */
    private static function build(): array
    {
        // Unidade escolhida (unit_id, ADR 0017). unit_label continua gravado (texto da unidade)
        // até a troca ser validada; sem unit_id, o texto é obrigatório onde já era.
        $unit = static fn (int $span = 3): array => ['label' => 'Unidade', 'type' => 'unit', 'span' => $span, 'hint' => 'Unidade cadastrada em Condomínios › Unidades'];
        $unitText = static fn (string $label, bool $list, int $span = 3, ?string $hint = null): array => [
            'label' => $label, 'type' => 'text', 'max' => 40, 'span' => $span, 'list' => $list, 'search' => $list,
            'hint' => $hint ?? 'Preenchido pela unidade escolhida; digite só se ela ainda não estiver cadastrada',
        ];
        $unitRequired = static fn (string $message = 'Escolha a unidade ou digite o texto da unidade.'): array => ['field' => 'unit_label', 'unless' => 'unit_id', 'message' => $message];

        $definitions = [
            'units' => [
                'page' => 'AP-006', 'table' => 'erp_units', 'route' => '/condominios/unidades',
                'api' => 'units', 'permission' => 'erp.units', 'label' => 'Unidades',
                'entity' => 'unidade', 'gender' => 'a', 'scope' => 'required', 'group' => 'condominios',
                'lead' => 'Unidades de cada condomínio. Proprietários, inquilinos, conselho, veículos, visitantes e animais se vinculam a elas.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'block' => ['label' => 'Bloco ou torre', 'type' => 'text', 'max' => 20, 'span' => 3, 'list' => true, 'search' => true, 'hint' => 'Vazio se o condomínio não tem blocos'],
                    'number' => ['label' => 'Unidade', 'type' => 'text', 'required' => true, 'max' => 16, 'span' => 3, 'list' => true, 'search' => true, 'hint' => 'Ex.: 101, Casa 3, Loja 2'],
                    'type' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true, 'options' => [
                        'apartamento' => 'Apartamento', 'casa' => 'Casa', 'sala' => 'Sala comercial', 'loja' => 'Loja', 'garagem' => 'Garagem', 'outro' => 'Outro',
                    ]],
                    'floor' => ['label' => 'Andar', 'type' => 'text', 'max' => 10, 'span' => 2],
                    'ideal_fraction' => ['label' => 'Fração ideal', 'type' => 'decimal', 'scale' => 6, 'min' => 0, 'max_value' => 1, 'span' => 3, 'hint' => 'Entre 0 e 1, ex.: 0,012500'],
                    'private_area' => ['label' => 'Área privativa (m²)', 'type' => 'decimal', 'scale' => 2, 'min' => 0, 'max_value' => 99999999.99, 'span' => 3],
                    // Rateio pelo percentual definido (ADR 0640): o percentual da convenção, separado da fração ideal.
                    'apportion_percent' => ['label' => 'Percentual definido no rateio (%)', 'type' => 'decimal', 'scale' => 4, 'min' => 0, 'max_value' => 100, 'span' => 3,
                        'hint' => 'Só para a fatura rateada pelo percentual definido; os das unidades somam 100%'],
                    'cib' => ['label' => 'Código CIB', 'type' => 'cib', 'span' => 3, 'search' => true, 'hint' => 'Cadastro Imobiliário Brasileiro (CPF do imóvel): 7 caracteres e o dígito'],
                    // Inscrição do IPTU (ADR 0764): vai na nota fiscal do condomínio, no grupo do imóvel, junto com o CIB.
                    'iptu_registration' => ['label' => 'Inscrição do IPTU', 'type' => 'text', 'max' => 30, 'span' => 3, 'search' => true, 'hint' => 'Inscrição imobiliária da prefeitura (no carnê do IPTU)'],
                    // Revisão de 15/11 (ADR 0310): marca da equipe; 'shown' troca o Sim/Não por Vazia/Ocupada na lista.
                    'is_vacant' => ['label' => 'Unidade vazia', 'type' => 'bool', 'span' => 6, 'list' => true, 'list_label' => 'Ocupação', 'shown' => ['Ocupada', 'Vazia'],
                        'hint' => 'Marque quando ninguém mora na unidade (sem proprietário residente nem inquilino).'],
                    // Configurações de cobrança (revisão de 15/11, etapa 2, ADR 0311; as mesmas da configuração em massa).
                    'due_day' => ['label' => 'Dia padrão de vencimento', 'type' => 'int', 'min' => 1, 'max_value' => 31, 'span' => 3, 'hint' => 'Mês sem esse dia: vence no último dia do mês'],
                    'apportionment_exempt' => ['label' => 'Unidade isenta de rateio', 'type' => 'bool', 'span' => 3, 'hint' => 'Fica fora das faturas geradas para o condomínio todo'],
                    'block_bill_merge' => ['label' => 'Bloquear unificação de boletos', 'type' => 'bool', 'span' => 6, 'hint' => 'Cada conta da unidade sai com boleto próprio, sem juntar rateio e fundo ao boleto da fatura'],
                    'postage_cents' => ['label' => 'Valor porte postal', 'type' => 'money', 'default' => 0, 'span' => 3, 'hint' => 'Zero = não cobra'],
                    'postage_payer' => ['label' => 'Responsável pelo porte postal', 'type' => 'select', 'default' => 'ambos', 'span' => 3, 'options' => ['ambos' => 'Ambos', 'proprietario' => 'Proprietário', 'inquilino' => 'Inquilino']],
                    'billing_responsible' => ['label' => 'Responsável pela cobrança', 'type' => 'select', 'default' => 'nao_definido', 'span' => 3, 'options' => ['nao_definido' => 'Não definido', 'proprietario' => 'Proprietário', 'inquilino' => 'Inquilino'], 'hint' => 'Os boletos saem em nome dele'],
                    'bill_address' => ['label' => 'Endereço do boleto', 'type' => 'select', 'default' => 'predio', 'span' => 3, 'options' => ['predio' => 'Prédio', 'correios' => 'Correios']],
                    'bill_email_to' => ['label' => 'Enviar e-mail para', 'type' => 'select', 'default' => 'responsavel', 'span' => 3, 'options' => ['responsavel' => 'Responsável', 'proprietario' => 'Proprietário', 'inquilino' => 'Inquilino', 'ambos' => 'Ambos']],
                    'reads_gas' => ['label' => 'Leitura de gás', 'type' => 'bool', 'span' => 3],
                    'reads_water' => ['label' => 'Leitura de água', 'type' => 'bool', 'span' => 3],
                    'reads_power' => ['label' => 'Leitura de energia elétrica', 'type' => 'bool', 'span' => 3],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                // Filtro "Ocupação" da lista (?ocupacao=ocupadas|vazias), pela marca acima (ADR 0310).
                'flag_filter' => ['field' => 'is_vacant', 'param' => 'ocupacao', 'label' => 'Ocupação', 'options' => ['ocupadas' => ['Ocupadas', 0], 'vazias' => ['Vazias', 1]]],
                // Bloco vazio conta como valor: "101" sem bloco não pode repetir no mesmo condomínio.
                'unique' => [['fields' => ['condominium_id', 'block', 'number'], 'nullable' => ['block'], 'message' => 'Já existe esta unidade neste condomínio.'],
                    ['fields' => ['cib'], 'message' => 'Este código CIB já está em outra unidade.']],
                'computed' => ['label'],
                // Não exclui unidade com cadastros ativos vinculados (RegistryInUse → 409).
                'referenced_by' => ['erp_residents', 'erp_board_members', 'erp_vehicles', 'erp_visitors', 'erp_pets', 'erp_linkable_areas', 'erp_entries', 'erp_visit_forecasts', 'erp_access_logs', 'erp_deliveries', 'erp_meters', 'erp_occurrences', 'erp_reservations', 'erp_waitlist', 'erp_moves'],
                'title' => 'number',
                'order' => 'label',
                // Ordem natural: bloco e depois número pelo tamanho, para 501 vir antes de 1808 (texto puro poria 1808 antes).
                'order_sql' => "CHAR_LENGTH(COALESCE(t.block, '')), COALESCE(t.block, ''), CHAR_LENGTH(t.number), t.number",
                // Proprietários e inquilinos ativos de cada unidade na listagem e na pesquisa (10/11).
                'people' => ['table' => 'erp_residents', 'see' => 'erp.residents.view', 'roles' => ['owner' => 'owners', 'tenant' => 'tenants'], 'labels' => ['owner' => 'Proprietário', 'tenant' => 'Inquilino']],
            ],
            'residents' => [
                'page' => 'AP-005', 'table' => 'erp_residents', 'route' => '/cadastros/proprietarios-e-inquilinos',
                'api' => 'residents', 'permission' => 'erp.residents', 'label' => 'Proprietários e inquilinos',
                'entity' => 'pessoa', 'gender' => 'a', 'scope' => 'required',
                'lead' => 'Proprietários, inquilinos, moradores e responsáveis financeiros de cada unidade.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'unit_id' => $unit(),
                    'unit_label' => $unitText('Unidade (texto)', true),
                    'relationship' => ['label' => 'Vínculo', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true, 'options' => [
                        'owner' => 'Proprietário', 'tenant' => 'Inquilino', 'resident' => 'Morador', 'financial' => 'Responsável financeiro',
                    ]],
                    // ADR 0687: ao digitar, sugere quem já está cadastrado (outra unidade, outro vínculo); quem não está é digitado inteiro.
                    'name' => ['label' => 'Nome completo ou razão social', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true,
                        'suggest' => ['kind' => 'person', 'sources' => 'residents', 'fill_email' => 'email']],
                    'document' => ['label' => 'CPF/CNPJ', 'type' => 'document', 'span' => 4, 'list' => true, 'search' => true, 'cnpj_lookup' => ['name' => 'razao_social', 'email' => 'email', 'phone' => 'phone']],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'span' => 6, 'suggest' => ['kind' => 'email', 'sources' => 'residents', 'fill_name' => 'name']],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'span' => 4, 'list' => true],
                    // ADR 0710 (Djalma, 29/11/2026): marcado, o botão "Enviar boas-vindas" pode mandar pelo WhatsApp deste número.
                    'phone_whatsapp' => ['label' => 'É WhatsApp', 'type' => 'bool', 'span' => 4],
                    'starts_on' => ['label' => 'Início do vínculo', 'type' => 'date', 'span' => 4],
                    'ends_on' => ['label' => 'Fim do vínculo', 'type' => 'date', 'span' => 4, 'after' => 'starts_on'],
                    'billing_by_email' => ['label' => 'Recebe boleto por e-mail', 'type' => 'bool', 'span' => 4],
                    // ADR 0800 (Djalma, 07/12/2026): opt-in da LGPD para o envio do boleto do mês pelo WhatsApp oficial (Cobrança › Envio pelo WhatsApp).
                    'billing_by_whatsapp' => ['label' => 'Recebe boleto pelo WhatsApp', 'type' => 'bool', 'span' => 4],
                    // ADR 0059: desmarcado = recebe comunicado geral; marcado = não recebe (o aviso de cobrança segue o opt-in acima).
                    'notices_opt_out' => ['label' => 'Não quer receber comunicados por e-mail', 'type' => 'bool', 'span' => 4],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'unit_label', 'relationship', 'document'], 'message' => 'Esta pessoa já tem este vínculo com a unidade.']],
                // ADR 0311: CPF/CNPJ não é obrigatório, mas não pode haver duas pessoas com o mesmo documento; e o
                // vínculo com fim já passado fica inativo sozinho.
                'same_person' => ['document' => 'document', 'name' => 'name', 'message' => 'Este CPF/CNPJ já está cadastrado para outra pessoa. Confira o documento ou use o mesmo nome do cadastro existente.'],
                'inactive_after' => 'ends_on',
                'requires' => [['field' => 'email', 'when' => 'billing_by_email', 'message' => 'Informe o e-mail para enviar o boleto.'],
                    ['field' => 'phone', 'when' => 'phone_whatsapp', 'message' => 'Informe o telefone que é WhatsApp.'],
                    ['field' => 'phone', 'when' => 'billing_by_whatsapp', 'message' => 'Informe o telefone (WhatsApp) para enviar o boleto.'], $unitRequired()],
                'order' => 'name',
            ],
            'board' => [
                'page' => 'AP-014', 'table' => 'erp_board_members', 'route' => '/cadastros/sindico-e-conselho',
                'api' => 'board-members', 'permission' => 'erp.board', 'label' => 'Síndico e conselho',
                'entity' => 'membro', 'gender' => 'o', 'scope' => 'required',
                'lead' => 'Síndico, subsíndico e conselho fiscal e consultivo de cada condomínio, com o mandato.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'role' => ['label' => 'Cargo', 'type' => 'select', 'required' => true, 'span' => 6, 'list' => true, 'filter' => true, 'options' => [
                        'sindico' => 'Síndico', 'subsindico' => 'Subsíndico', 'fiscal' => 'Conselheiro fiscal',
                        'consultivo' => 'Conselheiro consultivo', 'suplente' => 'Suplente',
                    ]],
                    'name' => ['label' => 'Nome ou razão social', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    'document' => ['label' => 'CPF/CNPJ', 'type' => 'document', 'span' => 4, 'search' => true, 'hint' => 'CNPJ para síndico profissional'],
                    'unit_id' => $unit(6),
                    'unit_label' => $unitText('Unidade (texto)', false, 6, 'Vazio para síndico profissional'),
                    // Mandato de 1 ou 2 anos (o máximo é 2): ao informar o início, a tela calcula o fim (início + anos − 1 dia).
                    'term_years' => ['label' => 'Duração do mandato', 'type' => 'select', 'required' => true, 'default' => '2', 'span' => 4, 'options' => ['1' => '1 ano', '2' => '2 anos'],
                        'hint' => 'O máximo é 2 anos'],
                    'term_starts_on' => ['label' => 'Início do mandato', 'type' => 'date', 'required' => true, 'span' => 4],
                    'term_ends_on' => ['label' => 'Fim do mandato', 'type' => 'date', 'required' => true, 'span' => 4, 'list' => true, 'after' => 'term_starts_on',
                        'max_years' => ['from' => 'term_starts_on', 'years' => 'term_years'], 'hint' => 'Calculado pela duração; dá para ajustar'],
                    // ADR 0151 (Djalma, 10/11/2026): e-mail e telefone obrigatórios; são o canal de comunicação com o conselho.
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'required' => true, 'span' => 6],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'required' => true, 'span' => 6, 'list' => true],
                    // ADR 0686 (Djalma, 27/11/2026): a pessoa vem dos moradores do prédio ou dos síndicos profissionais,
                    // escolhida no quadro "Escolher a pessoa" ou nas sugestões do nome (GET /api/v1/board-members/candidates).
                    // 'ref_lazy': as opções não vão no formulário (um prédio grande tem centenas de moradores); o servidor
                    // confere do mesmo jeito que existe, está ativo e é do mesmo condomínio.
                    'resident_id' => ['label' => 'Morador do prédio', 'type' => 'ref', 'ref' => 'residents', 'ref_label' => ['name'], 'ref_lazy' => true, 'span' => 6,
                        'not_with' => 'professional_manager_id', 'not_with_message' => 'Escolha o morador ou o síndico profissional, não os dois.',
                        'ref_message' => 'O morador escolhido não está ativo neste condomínio. Escolha outro ou desvincule.'],
                    'professional_manager_id' => ['label' => 'Síndico profissional', 'type' => 'ref', 'ref' => 'professional_managers', 'ref_label' => ['name'], 'ref_lazy' => true, 'span' => 6,
                        'only_if' => ['role' => ['sindico', 'subsindico']], 'only_if_message' => 'Síndico profissional só como síndico ou subsíndico. O conselho é formado por moradores.',
                        'ref_message' => 'Síndico profissional não encontrado ou inativo. Escolha outro em Cadastros › Síndicos profissionais.'],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12, 'hint' => 'Ex.: ata da assembleia que elegeu'],
                ],
                'single_active' => [['field' => 'role', 'value' => 'sindico', 'per' => 'condominium_id', 'message' => 'Este condomínio já tem um síndico ativo. Inative o atual antes de cadastrar outro.']],
                'order' => 'role',
                'title' => 'name',
            ],
            // ADR 0686 (Djalma, 27/11/2026): síndicos profissionais da Connect, escolhidos no cadastro "Síndico e conselho".
            // Da administradora (escopo none, como fornecedores e advogados): o mesmo síndico atende vários prédios.
            // Usa as permissões de "Síndico e conselho" (erp.board), sem permissão nova.
            'professional_managers' => [
                'page' => 'CN-013', 'table' => 'erp_professional_managers', 'route' => '/cadastros/sindicos-profissionais',
                'api' => 'professional-managers', 'permission' => 'erp.board', 'label' => 'Síndicos profissionais',
                'entity' => 'síndico profissional', 'gender' => 'o', 'scope' => 'none',
                'lead' => 'Síndicos profissionais (pessoa ou empresa) que a Connect indica aos condomínios. Escolha-os em Síndico e conselho.',
                'fields' => [
                    'name' => ['label' => 'Nome ou razão social', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    'document' => ['label' => 'CPF/CNPJ', 'type' => 'document', 'span' => 4, 'list' => true, 'search' => true,
                        'cnpj_lookup' => ['name' => 'razao_social', 'email' => 'email', 'phone' => 'phone'], 'hint' => 'Com o CNPJ, buscamos os dados na Receita'],
                    'contact_name' => ['label' => 'Responsável', 'type' => 'text', 'max' => 160, 'span' => 12, 'search' => true, 'hint' => 'Quem atende, quando o síndico profissional é uma empresa'],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'required' => true, 'span' => 6, 'list' => true],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'required' => true, 'span' => 6, 'list' => true],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['document'], 'message' => 'Já existe um síndico profissional com este CPF/CNPJ.']],
                'order' => 'name',
            ],
            'employees' => [
                'page' => 'AP-009', 'table' => 'erp_employees', 'route' => '/cadastros/funcionarios',
                'api' => 'employees', 'permission' => 'erp.employees', 'label' => 'Funcionários',
                'entity' => 'funcionário', 'gender' => 'o', 'scope' => 'required',
                'lead' => 'Funcionários próprios de cada condomínio.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'job' => ['label' => 'Função', 'type' => 'select', 'required' => true, 'span' => 6, 'list' => true, 'filter' => true, 'options' => [
                        'zelador' => 'Zelador', 'porteiro' => 'Porteiro', 'faxineiro' => 'Auxiliar de limpeza', 'jardineiro' => 'Jardineiro',
                        'manutencao' => 'Manutenção', 'vigia' => 'Vigia', 'administrativo' => 'Administrativo', 'outro' => 'Outra',
                    ]],
                    'name' => ['label' => 'Nome completo', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    'document' => ['label' => 'CPF', 'type' => 'cpf', 'required' => true, 'span' => 4, 'search' => true],
                    'hired_on' => ['label' => 'Admissão', 'type' => 'date', 'required' => true, 'span' => 4, 'list' => true],
                    'terminated_on' => ['label' => 'Desligamento', 'type' => 'date', 'span' => 4, 'after' => 'hired_on'],
                    'shift' => ['label' => 'Turno', 'type' => 'select', 'span' => 4, 'options' => [
                        'manha' => 'Manhã', 'tarde' => 'Tarde', 'noite' => 'Noite', '12x36' => '12x36', 'comercial' => 'Comercial',
                    ]],
                    'salary_cents' => ['label' => 'Salário', 'type' => 'money', 'span' => 4],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'span' => 4, 'list' => true],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'span' => 4],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'document'], 'message' => 'Já existe um funcionário com este CPF neste condomínio.']],
                'order' => 'name',
            ],
            'suppliers' => [
                'page' => 'AP-010', 'table' => 'erp_suppliers', 'route' => '/cadastros/fornecedores',
                'api' => 'suppliers', 'permission' => 'erp.suppliers', 'label' => 'Fornecedores',
                'entity' => 'fornecedor', 'gender' => 'o', 'scope' => 'none',
                'lead' => 'Fornecedores e prestadores de serviço da Connect, usados por todos os condomínios.',
                'fields' => [
                    'legal_name' => ['label' => 'Razão social ou nome', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    // Revisão de 15/11, etapa 3 (ADR 0312): CNPJ completo busca os dados na Receita e preenche os campos vazios.
                    'document' => ['label' => 'CNPJ/CPF', 'type' => 'document', 'required' => true, 'span' => 4, 'list' => true, 'search' => true,
                        'cnpj_lookup' => ['legal_name' => 'razao_social', 'trade_name' => 'nome_fantasia', 'email' => 'email', 'phone' => 'phone'], 'hint' => 'Com o CNPJ, buscamos os dados na Receita'],
                    'trade_name' => ['label' => 'Nome fantasia', 'type' => 'text', 'max' => 160, 'span' => 6, 'search' => true],
                    'category' => ['label' => 'Categoria', 'type' => 'select', 'required' => true, 'span' => 6, 'list' => true, 'filter' => true, 'options' => [
                        'manutencao' => 'Manutenção', 'limpeza' => 'Limpeza', 'seguranca' => 'Segurança', 'elevadores' => 'Elevadores',
                        'jardinagem' => 'Jardinagem', 'portaria' => 'Portaria', 'concessionaria' => 'Concessionária (água, luz, gás)', 'outros' => 'Outros',
                    ]],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'span' => 6],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'span' => 6, 'list' => true],
                    'bank_code' => ['label' => 'Banco (código)', 'type' => 'text', 'max' => 3, 'pattern' => '/^\d{3}$/', 'pattern_message' => 'Use o código de 3 dígitos do banco.', 'span' => 4],
                    'bank_agency' => ['label' => 'Agência', 'type' => 'text', 'max' => 10, 'pattern' => '/^[0-9-]{1,10}$/', 'pattern_message' => 'Use apenas números e hífen.', 'span' => 4],
                    'bank_account' => ['label' => 'Conta', 'type' => 'text', 'max' => 20, 'pattern' => '/^[0-9Xx-]{1,20}$/', 'pattern_message' => 'Use apenas números, X e hífen.', 'span' => 4],
                    'pix_key' => ['label' => 'Chave Pix', 'type' => 'text', 'max' => 140, 'span' => 6],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['document'], 'message' => 'Já existe um fornecedor com este documento.']],
                'order' => 'legal_name',
            ],
            'lawyers' => [
                'page' => 'AP-016', 'table' => 'erp_lawyers', 'route' => '/cadastros/advogados',
                'api' => 'lawyers', 'permission' => 'erp.lawyers', 'label' => 'Advogados',
                'entity' => 'advogado', 'gender' => 'o', 'scope' => 'none',
                'lead' => 'Advogados e escritórios parceiros para cobrança judicial e assessoria.',
                'fields' => [
                    'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    'oab' => ['label' => 'OAB', 'type' => 'oab', 'required' => true, 'span' => 4, 'list' => true, 'search' => true, 'hint' => 'UF e número, ex.: SP 123456'],
                    'document' => ['label' => 'CPF/CNPJ', 'type' => 'document', 'span' => 4, 'cnpj_lookup' => ['firm' => 'razao_social', 'email' => 'email', 'phone' => 'phone'],
                        'hint' => 'CPF do advogado ou CNPJ do escritório (com o CNPJ, buscamos os dados na Receita)'],
                    'firm' => ['label' => 'Escritório', 'type' => 'text', 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'span' => 6],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'span' => 6, 'list' => true],
                    'fee_percent' => ['label' => 'Honorários (%)', 'type' => 'percent', 'span' => 4],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['oab'], 'message' => 'Já existe um advogado com esta OAB.'], ['fields' => ['document'], 'message' => 'Já existe um advogado com este CPF/CNPJ.']],
                'order' => 'name',
            ],
            'vehicles' => [
                'page' => 'AP-011', 'table' => 'erp_vehicles', 'route' => '/cadastros/veiculos',
                'api' => 'vehicles', 'permission' => 'erp.vehicles', 'label' => 'Veículos',
                'entity' => 'veículo', 'gender' => 'o', 'scope' => 'required',
                'lead' => 'Veículos autorizados por unidade, para a portaria e o controle de vagas.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'unit_id' => $unit(),
                    'unit_label' => $unitText('Unidade (texto)', true),
                    'plate' => ['label' => 'Placa', 'type' => 'plate', 'required' => true, 'span' => 4, 'list' => true, 'search' => true],
                    'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 4, 'options' => ['carro' => 'Carro', 'moto' => 'Moto', 'utilitario' => 'Utilitário', 'outro' => 'Outro']],
                    'model' => ['label' => 'Marca e modelo', 'type' => 'text', 'max' => 80, 'span' => 4, 'list' => true, 'search' => true],
                    'color' => ['label' => 'Cor', 'type' => 'text', 'max' => 30, 'span' => 4, 'list' => true],
                    'parking_spot' => ['label' => 'Vaga', 'type' => 'text', 'max' => 20, 'span' => 4],
                    'owner_name' => ['label' => 'Responsável', 'type' => 'text', 'max' => 160, 'span' => 4, 'search' => true],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'plate'], 'message' => 'Esta placa já está cadastrada neste condomínio.']],
                'requires' => [$unitRequired()],
                'order' => 'plate',
            ],
            'visitors' => [
                'page' => 'AP-012', 'table' => 'erp_visitors', 'route' => '/cadastros/visitantes',
                'api' => 'visitors', 'permission' => 'erp.visitors', 'label' => 'Visitantes',
                'entity' => 'visitante', 'gender' => 'o', 'scope' => 'required',
                'lead' => 'Visitantes frequentes e prestadores autorizados por unidade.',
                'status' => ['active' => 'Liberado', 'inactive' => 'Bloqueado'],
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'unit_id' => ['label' => 'Unidade visitada'] + $unit(),
                    'unit_label' => $unitText('Unidade visitada (texto)', true),
                    'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    'document' => ['label' => 'Documento (CPF ou RG)', 'type' => 'id_document', 'span' => 4, 'list' => true, 'search' => true],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'span' => 4],
                    'permanent_access' => ['label' => 'Acesso permanente', 'type' => 'bool', 'span' => 4],
                    'valid_until' => ['label' => 'Autorizado até', 'type' => 'date', 'span' => 4, 'list' => true, 'hint' => 'Vazio quando o acesso é permanente'],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'requires' => [['field' => 'valid_until', 'unless' => 'permanent_access', 'message' => 'Informe até quando o acesso vale ou marque acesso permanente.'], $unitRequired('Escolha a unidade visitada ou digite o texto da unidade.')],
                'order' => 'name',
            ],
            'pets' => [
                'page' => 'AP-013', 'table' => 'erp_pets', 'route' => '/cadastros/animais-de-estimacao',
                'api' => 'pets', 'permission' => 'erp.pets', 'label' => 'Animais de estimação',
                'entity' => 'animal', 'gender' => 'o', 'scope' => 'required',
                'lead' => 'Animais de estimação por unidade.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'unit_id' => $unit(),
                    'unit_label' => $unitText('Unidade (texto)', true),
                    'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 80, 'span' => 6, 'list' => true, 'search' => true],
                    'species' => ['label' => 'Espécie', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true, 'options' => ['cao' => 'Cão', 'gato' => 'Gato', 'ave' => 'Ave', 'outro' => 'Outro']],
                    'size' => ['label' => 'Porte', 'type' => 'select', 'span' => 3, 'options' => ['pequeno' => 'Pequeno', 'medio' => 'Médio', 'grande' => 'Grande']],
                    'breed' => ['label' => 'Raça', 'type' => 'text', 'max' => 80, 'span' => 6, 'list' => true],
                    'tutor_name' => ['label' => 'Tutor', 'type' => 'text', 'max' => 160, 'span' => 6, 'search' => true],
                    'vaccinated' => ['label' => 'Vacinação em dia', 'type' => 'bool', 'span' => 6],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'requires' => [$unitRequired()],
                'order' => 'name',
            ],
            'contacts' => [
                'page' => 'AP-015', 'table' => 'erp_useful_contacts', 'route' => '/cadastros/contatos-uteis',
                'api' => 'useful-contacts', 'permission' => 'erp.contacts', 'label' => 'Contatos úteis',
                'entity' => 'contato', 'gender' => 'o', 'scope' => 'optional',
                'lead' => 'Telefones úteis para moradores e portaria. Sem condomínio, o contato vale para todos.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'span' => 6, 'list' => true, 'hint' => 'Vazio: vale para todos os condomínios'],
                    'service' => ['label' => 'Serviço', 'type' => 'select', 'required' => true, 'span' => 6, 'list' => true, 'filter' => true, 'options' => [
                        'emergencia' => 'Emergência', 'encanador' => 'Encanador', 'eletricista' => 'Eletricista', 'chaveiro' => 'Chaveiro',
                        'dedetizacao' => 'Dedetização', 'gas' => 'Gás', 'concessionaria' => 'Concessionária', 'outro' => 'Outro',
                    ]],
                    'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                    'phone' => ['label' => 'Telefone', 'type' => 'phone', 'required' => true, 'span' => 6, 'list' => true, 'search' => true],
                    'email' => ['label' => 'E-mail', 'type' => 'email', 'span' => 6],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'order' => 'name',
            ],
            // Módulo Condomínios (ADR 0015): áreas e patrimônio de cada condomínio.
            'common_areas' => [
                'page' => 'AP-008', 'table' => 'erp_common_areas', 'route' => '/condominios/areas-comuns',
                'api' => 'common-areas', 'group' => 'condominios', 'permission' => 'erp.common_areas', 'label' => 'Áreas comuns',
                'entity' => 'área comum', 'gender' => 'a', 'scope' => 'required',
                'lead' => 'Salão de festas, churrasqueira, academia e demais áreas que os moradores podem reservar.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'name' => ['label' => 'Nome da área', 'type' => 'text', 'required' => true, 'max' => 120, 'span' => 6, 'list' => true, 'search' => true],
                    'booking_mode' => ['label' => 'Reserva', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true, 'options' => [
                        'approval' => 'Exige aprovação', 'free' => 'Livre', 'blocked' => 'Bloqueada', 'none' => 'Não reservável',
                    ]],
                    'capacity' => ['label' => 'Capacidade (pessoas)', 'type' => 'int', 'min' => 1, 'max_value' => 10000, 'span' => 4, 'list' => true],
                    'booking_fee_cents' => ['label' => 'Taxa de reserva', 'type' => 'money', 'span' => 4, 'list' => true],
                    'min_advance_days' => ['label' => 'Antecedência mínima (dias)', 'type' => 'int', 'min' => 0, 'max_value' => 365, 'span' => 4],
                    'max_advance_days' => ['label' => 'Antecedência máxima (dias)', 'type' => 'int', 'min' => 0, 'max_value' => 730, 'span' => 4, 'not_below' => 'min_advance_days'],
                    'opening_time' => ['label' => 'Abre às', 'type' => 'time', 'span' => 2],
                    'closing_time' => ['label' => 'Fecha às', 'type' => 'time', 'span' => 2],
                    'rules' => ['label' => 'Regras de uso', 'type' => 'longtext', 'max' => 4000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'name'], 'message' => 'Já existe uma área com este nome neste condomínio.']],
                'order' => 'name',
            ],
            'linkable_areas' => [
                'page' => 'AP-007', 'table' => 'erp_linkable_areas', 'route' => '/condominios/areas-vinculaveis',
                'api' => 'linkable-areas', 'group' => 'condominios', 'permission' => 'erp.linkable_areas', 'label' => 'Áreas vinculáveis',
                'entity' => 'área vinculável', 'gender' => 'a', 'scope' => 'required',
                'lead' => 'Vagas de garagem, depósitos e boxes que podem ser vinculados a uma unidade.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true, 'options' => [
                        'vaga' => 'Vaga de garagem', 'deposito' => 'Depósito', 'box' => 'Box', 'outro' => 'Outro',
                    ]],
                    'identifier' => ['label' => 'Identificação', 'type' => 'text', 'required' => true, 'max' => 40, 'span' => 3, 'list' => true, 'search' => true, 'hint' => 'Ex.: G1-023'],
                    'unit_id' => ['label' => 'Unidade vinculada', 'hint' => 'Vazio: livre'] + $unit(4),
                    'unit_label' => $unitText('Unidade vinculada (texto)', true, 4),
                    'location' => ['label' => 'Localização', 'type' => 'text', 'max' => 120, 'span' => 4, 'hint' => 'Ex.: Subsolo 1'],
                    'fraction' => ['label' => 'Fração ideal (%)', 'type' => 'percent', 'span' => 4],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'kind', 'identifier'], 'message' => 'Já existe uma área deste tipo com esta identificação.']],
                'order' => 'identifier',
            ],
            'assets' => [
                'page' => 'AP-019', 'table' => 'erp_assets', 'route' => '/condominios/patrimonio',
                'api' => 'assets', 'group' => 'condominios', 'permission' => 'erp.assets', 'label' => 'Patrimônio',
                'entity' => 'bem', 'gender' => 'o', 'scope' => 'required',
                'lead' => 'Bens do condomínio: móveis, equipamentos, eletrônicos e ferramentas.',
                'status' => ['active' => 'Em uso', 'inactive' => 'Baixado'],
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'description' => ['label' => 'Descrição', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                    'asset_number' => ['label' => 'Número de patrimônio', 'type' => 'text', 'max' => 30, 'span' => 4, 'list' => true, 'search' => true, 'pattern' => '/^[0-9A-Za-z.\/-]{1,30}$/', 'pattern_message' => 'Use letras, números, ponto, barra ou hífen.'],
                    'category' => ['label' => 'Categoria', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true, 'options' => [
                        'mobiliario' => 'Mobiliário', 'equipamento' => 'Equipamento', 'eletronico' => 'Eletrônico', 'ferramenta' => 'Ferramenta',
                        'seguranca' => 'Segurança', 'lazer' => 'Lazer', 'outro' => 'Outro',
                    ]],
                    'condition' => ['label' => 'Estado', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'options' => [
                        'bom' => 'Bom', 'regular' => 'Regular', 'manutencao' => 'Em manutenção', 'inservivel' => 'Inservível',
                    ]],
                    'acquired_on' => ['label' => 'Data de aquisição', 'type' => 'date', 'span' => 4],
                    'value_cents' => ['label' => 'Valor de aquisição', 'type' => 'money', 'span' => 4, 'list' => true],
                    'location' => ['label' => 'Localização', 'type' => 'text', 'max' => 120, 'span' => 4],
                    'supplier_name' => ['label' => 'Fornecedor', 'type' => 'text', 'max' => 160, 'span' => 6],
                    'invoice_number' => ['label' => 'Nota fiscal nº', 'type' => 'text', 'max' => 30, 'span' => 6],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'asset_number'], 'message' => 'Este número de patrimônio já existe neste condomínio.']],
                'order' => 'description',
            ],
            // Plano de contas (AP-160, ADR 0019): base do núcleo financeiro. Sem condomínio é o plano
            // padrão da Connect; contas próprias de um condomínio completam o padrão.
            'chart' => [
                'page' => 'AP-160', 'table' => 'erp_chart_accounts', 'route' => '/configuracoes/plano-de-contas',
                'api' => 'chart-accounts', 'permission' => 'erp.chart', 'label' => 'Plano de contas',
                'entity' => 'conta', 'gender' => 'a', 'scope' => 'optional', 'group' => 'configuracoes',
                'lead' => 'Contas de receita e despesa e as contas patrimoniais do balanço (ativo, passivo e patrimônio líquido). Sem condomínio, a conta faz parte do plano padrão da Connect e vale para todos.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'span' => 6, 'list' => true, 'hint' => 'Vazio: plano padrão da Connect (todos os condomínios)'],
                    'code' => ['label' => 'Código', 'type' => 'text', 'required' => true, 'max' => 30, 'span' => 3, 'list' => true, 'search' => true,
                        'pattern' => '/^\d{1,3}(\.\d{1,4}){0,5}$/', 'pattern_message' => 'Use números separados por ponto, ex.: 1, 1.01, 1.01.002.', 'hint' => 'Ex.: 2.01.003'],
                    'nature' => ['label' => 'Natureza', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true, 'options' => ['receita' => 'Receita', 'despesa' => 'Despesa',
                        // ADR 0167: contas patrimoniais (Balanço, AP-081). Não recebem lançamento: o lançamento é de receita ou despesa.
                        'asset' => 'Ativo', 'liability' => 'Passivo', 'equity' => 'Patrimônio líquido']],
                    'name' => ['label' => 'Nome da conta', 'type' => 'text', 'required' => true, 'max' => 120, 'span' => 8, 'list' => true, 'search' => true],
                    'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'options' => ['sintetica' => 'Sintética (agrupa)', 'analitica' => 'Analítica (recebe lançamentos)']],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                // Mesmo código não se repete no plano padrão nem no mesmo condomínio.
                'unique' => [['fields' => ['condominium_id', 'code'], 'nullable' => ['condominium_id'], 'message' => 'Já existe uma conta com este código neste plano.']],
                // Conta-pai = código sem o último segmento; precisa existir (no condomínio ou no padrão),
                // ser sintética e ter a mesma natureza. Conta com filhas não sai (RegistryInUse).
                'hierarchy' => ['field' => 'code', 'separator' => '.', 'parent_kind' => ['kind', 'sintetica'], 'same' => 'nature'],
                'title' => 'name',
                'order' => 'code',
            ],
            // Tipos de faturas (AP-168, ADR 0020): o que se cobra das unidades (taxa condominial,
            // fundo de reserva, rateio extra) e em qual conta de receita isso entra.
            'invoice_types' => [
                'page' => 'AP-168', 'table' => 'erp_invoice_types', 'route' => '/configuracoes/tipos-de-faturas',
                'api' => 'invoice-types', 'permission' => 'erp.invoice_types', 'label' => 'Tipos de faturas',
                'entity' => 'tipo de fatura', 'gender' => 'o', 'scope' => 'optional', 'group' => 'configuracoes',
                'lead' => 'O que é cobrado das unidades e a conta de receita de cada cobrança. Sem condomínio, o tipo vale para todos.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'span' => 6, 'list' => true, 'hint' => 'Vazio: tipo padrão da Connect (todos os condomínios)'],
                    'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 80, 'span' => 6, 'list' => true, 'search' => true, 'hint' => 'Ex.: Taxa condominial, Fundo de reserva'],
                    'chart_account_id' => ['label' => 'Conta de receita', 'type' => 'ref', 'required' => true, 'span' => 6,
                        'ref' => 'chart', 'ref_where' => ['kind' => 'analitica', 'nature' => 'receita'], 'ref_label' => ['code', 'name'],
                        'ref_message' => 'Escolha uma conta analítica de receita ativa do plano de contas.',
                        'hint' => 'Conta analítica de receita do plano de contas'],
                    'recurrence' => ['label' => 'Recorrência', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true, 'options' => ['mensal' => 'Mensal', 'avulsa' => 'Avulsa']],
                    'default_amount_cents' => ['label' => 'Valor padrão', 'type' => 'money', 'span' => 3, 'list' => true, 'hint' => 'Opcional'],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'name'], 'nullable' => ['condominium_id'], 'message' => 'Já existe um tipo de fatura com este nome neste plano.']],
                // ADR 0163: na API com condominium_id, o tipo do condomínio com o mesmo nome prevalece sobre o padrão.
                'override' => 'name',
                'order' => 'name',
            ],
            // Centros de custo (CN-002, ADR 0021): onde a despesa ou a receita acontece (portaria,
            // limpeza, obra do bloco B). Sem condomínio = padrão da Connect.
            'cost_centers' => [
                'page' => 'CN-002', 'table' => 'erp_cost_centers', 'route' => '/financeiro/centros-de-custo',
                'api' => 'cost-centers', 'permission' => 'erp.cost_centers', 'label' => 'Centros de custo',
                'entity' => 'centro de custo', 'gender' => 'o', 'scope' => 'optional', 'group' => 'financeiro',
                'lead' => 'Agrupam lançamentos por área ou projeto. Sem condomínio, o centro de custo vale para todos.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'span' => 6, 'list' => true, 'hint' => 'Vazio: centro de custo padrão da Connect (todos os condomínios)'],
                    'code' => ['label' => 'Código', 'type' => 'text', 'required' => true, 'max' => 20, 'span' => 2, 'list' => true, 'search' => true,
                        'pattern' => '/^[0-9A-Za-z][0-9A-Za-z._-]{0,19}$/', 'pattern_message' => 'Use letras, números, ponto, hífen ou sublinhado (até 20).'],
                    'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 120, 'span' => 4, 'list' => true, 'search' => true, 'hint' => 'Ex.: Portaria, Limpeza, Obra do bloco B'],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'unique' => [['fields' => ['condominium_id', 'code'], 'nullable' => ['condominium_id'], 'message' => 'Já existe um centro de custo com este código neste plano.']],
                'order' => 'code',
            ],
            // Contas bancárias (CN-003, ADR 0021): onde o dinheiro do condomínio fica. Sem segredos:
            // credenciais de API bancária ficam fora deste cadastro (BANKING_INTEGRATIONS.md).
            'bank_accounts' => [
                'page' => 'CN-003', 'table' => 'erp_bank_accounts', 'route' => '/financeiro/contas-bancarias',
                'api' => 'bank-accounts', 'permission' => 'erp.bank_accounts', 'label' => 'Contas bancárias',
                'entity' => 'conta bancária', 'gender' => 'a', 'scope' => 'required', 'group' => 'financeiro',
                'lead' => 'Contas correntes, poupanças e aplicações de cada condomínio. Uma delas é a principal.',
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'name' => ['label' => 'Apelido', 'type' => 'text', 'required' => true, 'max' => 80, 'span' => 6, 'list' => true, 'search' => true, 'hint' => 'Ex.: Conta movimento'],
                    'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 3, 'filter' => true, 'options' => ['corrente' => 'Conta corrente', 'poupanca' => 'Poupança', 'aplicacao' => 'Aplicação']],
                    // ADR 0688: caixinha = aplicação no mesmo banco da conta corrente, como os bancos fazem hoje.
                    // Banco, agência e conta vêm da conta corrente ligada e não se digitam de novo.
                    'is_pocket' => ['label' => 'Caixinha no mesmo banco da conta corrente', 'type' => 'bool', 'span' => 3,
                        'only_if' => ['kind' => 'aplicacao'], 'only_if_message' => 'Só uma conta de tipo aplicação pode ser caixinha.'],
                    // ADR 0170 e 0149: a aplicação aponta para a conta corrente de onde sai e para onde volta o dinheiro.
                    'parent_bank_account_id' => ['label' => 'Conta corrente da aplicação', 'type' => 'ref', 'span' => 6, 'ref' => 'bank_accounts',
                        'ref_where' => ['kind' => 'corrente'], 'ref_label' => ['name', 'bank_code', 'account_number'],
                        'ref_message' => 'Escolha uma conta corrente ativa do mesmo condomínio.',
                        'only_if' => ['kind' => 'aplicacao'], 'only_if_message' => 'Só uma conta de tipo aplicação é ligada a uma conta corrente.',
                        'hint' => 'Aplicar tira desta conta e resgatar devolve para ela. Na caixinha, banco, agência e conta são os desta conta'],
                    'bank_code' => ['label' => 'Banco (código)', 'type' => 'text', 'required' => true, 'max' => 3, 'span' => 2, 'list' => true, 'hide_if' => 'is_pocket',
                        'pattern' => '/^\d{3}$/', 'pattern_message' => 'Use o código de 3 dígitos do banco (COMPE).'],
                    'branch' => ['label' => 'Agência', 'type' => 'text', 'required' => true, 'max' => 10, 'span' => 2, 'list' => true, 'hide_if' => 'is_pocket',
                        'pattern' => '/^\d{1,5}(-[\dXx])?$/', 'pattern_message' => 'Agência inválida (ex.: 1234 ou 1234-5).'],
                    'account_number' => ['label' => 'Conta', 'type' => 'text', 'required' => true, 'max' => 20, 'span' => 3, 'list' => true, 'search' => true, 'hide_if' => 'is_pocket',
                        'pattern' => '/^\d{1,15}-[\dXx]$/', 'pattern_message' => 'Conta com dígito (ex.: 123456-7).'],
                    'wallet' => ['label' => 'Carteira de cobrança', 'type' => 'text', 'max' => 20, 'span' => 2, 'hint' => 'Quando houver'],
                    'opening_balance_cents' => ['label' => 'Saldo inicial', 'type' => 'money', 'span' => 3, 'list' => true],
                    'opened_on' => ['label' => 'Data do saldo inicial', 'type' => 'date', 'span' => 3],
                    'is_main' => ['label' => 'Conta principal', 'type' => 'bool', 'span' => 3, 'list' => true],
                    'cost_center_id' => ['label' => 'Centro de custo padrão', 'type' => 'ref', 'span' => 6,
                        'ref' => 'cost_centers', 'ref_label' => ['code', 'name'],
                        'ref_message' => 'Escolha um centro de custo ativo do padrão ou deste condomínio.', 'hint' => 'Opcional; sugerido nos lançamentos desta conta'],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                // ADR 0688: a caixinha repete banco, agência e conta da conta corrente, por isso fica fora da comparação.
                'unique' => [['fields' => ['condominium_id', 'bank_code', 'branch', 'account_number'], 'unless' => 'is_pocket',
                    'message' => 'Esta conta já está cadastrada neste condomínio. Se for uma aplicação no mesmo banco, marque "Caixinha no mesmo banco da conta corrente".']],
                'inherit' => ['when' => 'is_pocket', 'from' => 'parent_bank_account_id', 'fields' => ['bank_code', 'branch', 'account_number']],
                'single_active' => [['field' => 'is_main', 'value' => 1, 'per' => 'condominium_id', 'message' => 'Este condomínio já tem uma conta principal ativa. Desmarque a atual antes.']],
                'requires' => [['field' => 'opened_on', 'when' => 'opening_balance_cents', 'message' => 'Informe a data do saldo inicial.'],
                    ['field' => 'parent_bank_account_id', 'when' => 'is_pocket', 'message' => 'Escolha a conta corrente da caixinha.']],
                'order' => 'name',
            ],
            // Lançamentos (AP-020, ADR 0022): receitas e despesas do condomínio. A conta do plano de
            // contas precisa ser analítica e da mesma natureza; pago exige a conta bancária.
            'entries' => [
                'page' => 'AP-020', 'table' => 'erp_entries', 'route' => '/financeiro/lancamentos',
                'api' => 'entries', 'permission' => 'erp.entries', 'label' => 'Lançamentos',
                'entity' => 'lançamento', 'gender' => 'o', 'scope' => 'required', 'group' => 'financeiro',
                'lead' => 'Receitas e despesas de cada condomínio, com conta, centro de custo, vencimento e pagamento.',
                'status' => ['active' => 'Válido', 'inactive' => 'Cancelado'],
                'fields' => [
                    'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true],
                    'nature' => ['label' => 'Natureza', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true, 'options' => ['receita' => 'Receita', 'despesa' => 'Despesa']],
                    'competence' => ['label' => 'Competência', 'type' => 'text', 'required' => true, 'max' => 7, 'span' => 3, 'list' => true, 'search' => true, 'month' => true,
                        'pattern' => '/^\d{4}-(0[1-9]|1[0-2])$/', 'pattern_message' => 'Escolha o mês e o ano, ex.: nov/2026.', 'hint' => 'Mês e ano, ex.: nov/2026'],
                    'description' => ['label' => 'Descrição', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                    'amount_cents' => ['label' => 'Valor', 'type' => 'money', 'required' => true, 'positive' => true, 'span' => 4, 'list' => true],
                    'chart_account_id' => ['label' => 'Conta do plano de contas', 'type' => 'ref', 'required' => true, 'span' => 6,
                        // ADR 0152: só contas de receita ou despesa; as patrimoniais (7/8/9, ex.: 8.1 Contas a pagar)
                        // são do Balanço e não recebem lançamento. O formulário mostra só as da natureza escolhida.
                        'ref' => 'chart', 'ref_where' => ['kind' => 'analitica', 'nature' => ['receita', 'despesa']], 'ref_label' => ['code', 'name'],
                        'ref_match' => ['nature' => 'nature'], 'ref_match_message' => 'A conta precisa ter a mesma natureza do lançamento (receita ou despesa).',
                        'ref_message' => 'Escolha uma conta analítica de receita ou despesa do plano de contas.',
                        'ref_empty' => ['text' => 'Nenhuma conta de receita ou despesa ativa. Cadastre em Plano de contas.', 'route' => '/configuracoes/plano-de-contas'],
                        'hint' => 'Conta de receita ou despesa (ex.: 2.04.01 Manutenção elétrica)'],
                    'cost_center_id' => ['label' => 'Centro de custo', 'type' => 'ref', 'span' => 6, 'ref' => 'cost_centers', 'ref_label' => ['code', 'name'],
                        'ref_message' => 'Escolha um centro de custo ativo do padrão ou deste condomínio.'],
                    // Conta relacionada (Nova Receita, modelo 8, ADR 0329): a conta que o lançamento cobre ou à qual se refere
                    // (ex.: "Rateio de obra" ligado à despesa de obras). Opcional, só informativa nos relatórios.
                    'related_account_id' => ['label' => 'Conta relacionada', 'type' => 'ref', 'span' => 6, 'ref' => 'chart',
                        'ref_where' => ['kind' => 'analitica', 'nature' => ['receita', 'despesa']], 'ref_label' => ['code', 'name'],
                        'ref_message' => 'Escolha uma conta analítica de receita ou despesa do plano de contas.',
                        'hint' => 'Opcional: a despesa ou receita a que este lançamento se refere'],
                    'due_on' => ['label' => 'Vencimento', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                    'paid_on' => ['label' => 'Pago em', 'type' => 'date', 'span' => 3, 'list' => true, 'hint' => 'Vazio enquanto estiver em aberto'],
                    'bank_account_id' => ['label' => 'Conta bancária', 'type' => 'ref', 'span' => 6, 'ref' => 'bank_accounts', 'ref_label' => ['name', 'bank_code', 'account_number'],
                        'ref_message' => 'Escolha uma conta bancária ativa deste condomínio.', 'hint' => 'Obrigatória quando o lançamento está pago'],
                    'supplier_id' => ['label' => 'Fornecedor', 'type' => 'ref', 'span' => 6, 'ref' => 'suppliers', 'ref_label' => ['legal_name'],
                        'ref_message' => 'Escolha um fornecedor ativo.'],
                    // Contas da semana no Meu Dia (ADR 0706): débito automático aparece no dia para conferir se caiu.
                    'payment_method' => ['label' => 'Como paga', 'type' => 'select', 'span' => 6, 'list' => false, 'filter' => true, 'options' => self::PAYMENT_METHODS,
                        'hint' => 'Débito automático aparece no Meu Dia para conferir se caiu'],
                    'unit_id' => ['hint' => 'Unidade que deve a receita (faturas preenchem sozinhas)'] + $unit(6),
                    'document_number' => ['label' => 'Nº do documento', 'type' => 'text', 'max' => 40, 'span' => 6, 'search' => true, 'hint' => 'Nota fiscal, recibo ou boleto'],
                    'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
                ],
                'requires' => [['field' => 'bank_account_id', 'when' => 'paid_on', 'message' => 'Informe a conta bancária do pagamento.']],
                // Filtro de datas (teste do manual, 01/12/2026): vencimento de/até na lista.
                'date_filter' => ['field' => 'due_on', 'label' => 'Vencimento'],
                // Situação do pagamento (pedido do Djalma, 04/12/2026, ADR 0753): ?pagamento=pagas|em-aberto.
                'flag_filter' => ['field' => 'paid_on', 'param' => 'pagamento', 'label' => 'Pagamento', 'options' => ['pagas' => ['Pagas', 'filled'], 'em-aberto' => ['Em aberto', 'empty']]],
                // Competência fechada no fechamento mensal trava criação, alteração e exclusão (ADR 0031).
                'closing_lock' => 'competence',
                'origin_lock' => self::INVOICE_LOCK,
                'receipt_lock' => self::RECEIPT_LOCK,
                'title' => 'description',
                'order' => 'due_on',
            ],
        ];

        // Lançamentos fixos (AP-021, ADR 0027): modelos que geram o lançamento de cada competência
        // (RecurringEntries::generate). Mesmas regras de conta e natureza dos lançamentos.
        $recurring = $definitions['entries']['fields'];
        unset($recurring['competence'], $recurring['due_on'], $recurring['paid_on'], $recurring['document_number'], $recurring['unit_id'], $recurring['related_account_id']);
        $recurring['bank_account_id']['hint'] = 'Conta sugerida; o lançamento gerado nasce em aberto';
        $recurring['day_of_month'] = ['label' => 'Dia do vencimento', 'type' => 'int', 'required' => true, 'min' => 1, 'max_value' => 28, 'span' => 3, 'list' => true, 'hint' => '1 a 28 (ou o nº do dia útil)'];
        // ADR 0706: salário no 5º dia útil; valor de água e telefone muda todo mês (o informado é o previsto).
        $recurring['due_rule'] = ['label' => 'Conta o dia', 'type' => 'select', 'span' => 3, 'options' => ['day' => 'Dia do mês', 'business_day' => 'Dia útil do mês'],
            'default' => 'day', 'hint' => 'Dia útil: 5 = 5º dia útil'];
        $recurring['amount_varies'] = ['label' => 'Valor muda todo mês (o valor acima é o previsto)', 'type' => 'bool', 'span' => 6];
        $recurring['payment_method']['list'] = true;
        $recurring['starts_competence'] = ['label' => 'Primeira competência', 'type' => 'text', 'required' => true, 'max' => 7, 'span' => 3, 'list' => true, 'month' => true,
            'pattern' => '/^\d{4}-(0[1-9]|1[0-2])$/', 'pattern_message' => 'Escolha o mês e o ano, ex.: nov/2026.', 'hint' => 'Mês e ano, ex.: nov/2026'];
        $recurring['ends_competence'] = ['label' => 'Última competência', 'type' => 'text', 'max' => 7, 'span' => 3, 'list' => true, 'after' => 'starts_competence', 'month' => true,
            'pattern' => '/^\d{4}-(0[1-9]|1[0-2])$/', 'pattern_message' => 'Escolha o mês e o ano, ex.: dez/2026.', 'hint' => 'Vazio = sem fim'];
        $notes = $recurring['notes'];
        unset($recurring['notes']);
        $recurring['notes'] = $notes;
        $definitions['recurring_entries'] = [
            'page' => 'AP-021', 'table' => 'erp_recurring_entries', 'route' => '/financeiro/lancamentos-fixos',
            'api' => 'recurring-entries', 'permission' => 'erp.recurring_entries', 'label' => 'Lançamentos fixos',
            'entity' => 'lançamento fixo', 'gender' => 'o', 'scope' => 'required', 'group' => 'financeiro',
            'lead' => 'Receitas e despesas que se repetem todo mês. Gere os lançamentos de uma competência sem duplicar os já gerados.',
            'fields' => $recurring,
            'title' => 'description',
            'order' => 'description',
        ];

        // Contas a pagar (AP-022) e a receber (AP-023), ADR 0024: visões dos lançamentos em aberto
        // (sem segunda tabela). Gravam sempre a natureza da visão; preencher "Pago em" dá baixa e o
        // lançamento sai da visão (continua em Lançamentos). Mesmas permissões de erp.entries.
        foreach ([
            'payables' => ['AP-022', 'despesa', '/financeiro/contas-a-pagar', 'payables', 'Contas a pagar', 'conta a pagar', 'Despesas em aberto, por vencimento. Informe "Pago em" e a conta bancária para dar baixa.'],
            'receivables' => ['AP-023', 'receita', '/financeiro/contas-a-receber', 'receivables', 'Contas a receber', 'conta a receber', 'Receitas em aberto, por vencimento. Informe "Pago em" e a conta bancária para dar baixa.'],
        ] as $slug => [$page, $nature, $route, $api, $label, $entity, $lead]) {
            $fields = $definitions['entries']['fields'];
            unset($fields['nature']);
            $fields['chart_account_id']['ref_where']['nature'] = $nature;
            $fields['paid_on']['hint'] = 'Preencha para dar baixa';
            $definitions[$slug] = [
                'page' => $page, 'table' => 'erp_entries', 'route' => $route, 'api' => $api,
                'permission' => 'erp.entries', 'label' => $label, 'entity' => $entity, 'gender' => 'a',
                'scope' => 'required', 'group' => 'financeiro', 'lead' => $lead,
                'status' => $definitions['entries']['status'],
                'fields' => $fields,
                'base_where' => ['nature' => $nature, 'paid_on' => null],
                'date_filter' => ['field' => 'due_on', 'label' => 'Vencimento'],
                'fixed' => ['nature' => $nature],
                'requires' => $definitions['entries']['requires'],
                'closing_lock' => 'competence',
                'origin_lock' => self::INVOICE_LOCK,
                'receipt_lock' => self::RECEIPT_LOCK,
                'title' => 'description',
                'order' => 'due_on',
            ];
        }

        // Portaria (AP-131 a AP-135, ADR 0042), grupo Operacional. Tudo por condomínio (ADR-002).
        $condo = ['label' => 'Condomínio', 'type' => 'condominium', 'required' => true, 'span' => 6, 'list' => true];
        $notesField = ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12];
        $gatehouseRef = ['label' => 'Portaria', 'type' => 'ref', 'span' => 6, 'ref' => 'gatehouses', 'ref_label' => ['name'],
            'ref_message' => 'Escolha uma portaria ativa deste condomínio.'];
        $definitions['gatehouses'] = [
            'page' => 'AP-131', 'table' => 'erp_gatehouses', 'route' => '/operacional/gerenciamento',
            'api' => 'gatehouses', 'permission' => 'erp.gatehouses', 'label' => 'Portarias',
            'entity' => 'portaria', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Portarias de cada condomínio: presencial, remota ou híbrida, turnos e responsável.',
            'fields' => [
                'condominium_id' => $condo,
                'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 80, 'span' => 6, 'list' => true, 'search' => true, 'hint' => 'Ex.: Portaria principal'],
                'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true,
                    'options' => ['presencial' => 'Presencial', 'remota' => 'Remota', 'hibrida' => 'Híbrida']],
                'shifts' => ['label' => 'Turnos', 'type' => 'int', 'min' => 1, 'max_value' => 6, 'span' => 2, 'list' => true],
                'manager_name' => ['label' => 'Responsável', 'type' => 'text', 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'phone' => ['label' => 'Telefone', 'type' => 'phone', 'span' => 6],
                'notes' => $notesField,
            ],
            'order' => 'name',
        ];
        $definitions['visit_forecasts'] = [
            'page' => 'AP-132', 'table' => 'erp_visit_forecasts', 'route' => '/operacional/previsao-de-visita',
            'api' => 'visit-forecasts', 'permission' => 'erp.visit_forecasts', 'label' => 'Previsão de visita',
            'entity' => 'visita prevista', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Visitas avisadas pela unidade, para a portaria liberar na data.',
            'status' => ['active' => 'Prevista', 'done' => 'Realizada', 'inactive' => 'Cancelada'],
            'fields' => [
                'condominium_id' => $condo,
                'unit_id' => ['label' => 'Unidade', 'required' => true, 'list' => true] + $unit(6),
                'visitor_name' => ['label' => 'Visitante', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                'visitor_document' => ['label' => 'Documento (CPF ou RG)', 'type' => 'id_document', 'span' => 4, 'search' => true],
                'expected_on' => ['label' => 'Data', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'expected_until' => ['label' => 'Até', 'type' => 'date', 'span' => 3, 'after' => 'expected_on', 'hint' => 'Vazio = só no dia'],
                'authorized_by' => ['label' => 'Autorizado por', 'type' => 'text', 'max' => 160, 'span' => 6, 'list' => true],
                'notes' => $notesField,
            ],
            'title' => 'visitor_name',
            'order' => 'expected_on',
        ];
        $definitions['access_logs'] = [
            'page' => 'AP-133', 'table' => 'erp_access_logs', 'route' => '/operacional/registro-de-acessos',
            'api' => 'access-logs', 'permission' => 'erp.access_logs', 'label' => 'Registro de acessos',
            'entity' => 'acesso', 'gender' => 'o', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Entradas e saídas registradas na portaria: visitantes, prestadores, entregadores e moradores.',
            'status' => ['active' => 'Registrado', 'inactive' => 'Cancelado'],
            'fields' => [
                'condominium_id' => $condo,
                'unit_id' => ['label' => 'Unidade', 'list' => true] + $unit(6),
                'person_name' => ['label' => 'Pessoa', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                'person_document' => ['label' => 'Documento (CPF ou RG)', 'type' => 'id_document', 'span' => 4, 'search' => true],
                'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true,
                    'options' => ['visitante' => 'Visitante', 'prestador' => 'Prestador', 'entregador' => 'Entregador', 'morador' => 'Morador']],
                'plate' => ['label' => 'Placa', 'type' => 'plate', 'span' => 2, 'search' => true],
                'entered_on' => ['label' => 'Entrada', 'type' => 'date', 'required' => true, 'span' => 2, 'list' => true],
                'entered_time' => ['label' => 'Hora', 'type' => 'time', 'required' => true, 'span' => 2, 'list' => true],
                'left_time' => ['label' => 'Saída', 'type' => 'time', 'span' => 2, 'hint' => 'No mesmo dia'],
                'gatehouse_id' => $gatehouseRef,
                'visit_forecast_id' => ['label' => 'Visita prevista', 'type' => 'ref', 'span' => 6, 'ref' => 'visit_forecasts', 'ref_label' => ['visitor_name', 'expected_on'],
                    'ref_message' => 'Escolha uma visita prevista (não cancelada nem realizada) deste condomínio.'],
                'notes' => $notesField,
            ],
            'title' => 'person_name',
            'order' => 'entered_on',
        ];
        $definitions['lost_found'] = [
            'page' => 'AP-134', 'table' => 'erp_lost_found', 'route' => '/operacional/achados-e-perdidos',
            'api' => 'lost-found', 'permission' => 'erp.lost_found', 'label' => 'Achados e perdidos',
            'entity' => 'item', 'gender' => 'o', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Itens encontrados no condomínio e a quem foram devolvidos.',
            'status' => ['active' => 'Guardado', 'returned' => 'Devolvido', 'discarded' => 'Descartado'],
            'fields' => [
                'condominium_id' => $condo,
                'item' => ['label' => 'Item', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'location' => ['label' => 'Local', 'type' => 'text', 'max' => 120, 'span' => 6, 'list' => true],
                'found_on' => ['label' => 'Encontrado em', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'found_by' => ['label' => 'Encontrado por', 'type' => 'text', 'max' => 160, 'span' => 3],
                'returned_on' => ['label' => 'Devolvido em', 'type' => 'date', 'span' => 3, 'after' => 'found_on'],
                'returned_to' => ['label' => 'Devolvido a', 'type' => 'text', 'max' => 160, 'span' => 3, 'search' => true],
                'notes' => $notesField,
            ],
            'requires' => [['field' => 'returned_to', 'when' => 'returned_on', 'message' => 'Informe a quem o item foi devolvido.']],
            'title' => 'item',
            'order' => 'found_on',
        ];
        $definitions['deliveries'] = [
            'page' => 'AP-135', 'table' => 'erp_deliveries', 'route' => '/operacional/entregas',
            'api' => 'deliveries', 'permission' => 'erp.deliveries', 'label' => 'Entregas',
            'entity' => 'entrega', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Encomendas recebidas pela portaria. Informe a retirada para dar baixa.',
            'status' => ['active' => 'Aguardando retirada', 'picked_up' => 'Retirada', 'inactive' => 'Cancelada'],
            'fields' => [
                'condominium_id' => $condo,
                'unit_id' => ['label' => 'Unidade', 'required' => true, 'list' => true] + $unit(6),
                'recipient' => ['label' => 'Destinatário', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'carrier' => ['label' => 'Transportadora', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true,
                    'options' => ['correios' => 'Correios', 'mercado_livre' => 'Mercado Livre', 'amazon' => 'Amazon', 'outra' => 'Outra']],
                'tracking_code' => ['label' => 'Código de rastreio', 'type' => 'text', 'max' => 60, 'span' => 3, 'search' => true],
                'received_on' => ['label' => 'Recebida em', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'received_time' => ['label' => 'Hora', 'type' => 'time', 'span' => 3],
                'picked_up_on' => ['label' => 'Retirada em', 'type' => 'date', 'span' => 3, 'list' => true, 'after' => 'received_on'],
                'picked_up_by' => ['label' => 'Retirada por', 'type' => 'text', 'max' => 160, 'span' => 3],
                'gatehouse_id' => $gatehouseRef,
                'notes' => $notesField,
            ],
            'requires' => [['field' => 'picked_up_by', 'when' => 'picked_up_on', 'message' => 'Informe quem retirou a entrega.']],
            'title' => 'recipient',
            'order' => 'received_on',
        ];

        // Configurações (ADR 0085): banners do aplicativo (AP-156) e impostos (AP-164). Sem condomínio = vale para todos.
        // O banner é só texto, sem link (sem risco de phishing nem de HTML); o imposto é referência para a retenção.
        $definitions['banners'] = [
            'page' => 'AP-156', 'table' => 'erp_banners', 'route' => '/configuracoes/banners',
            'api' => 'banners', 'permission' => 'erp.settings', 'label' => 'Banners', 'group' => 'configuracoes',
            'entity' => 'banner', 'gender' => 'o', 'scope' => 'optional',
            'lead' => 'Avisos curtos no topo do aplicativo, por período. Sem condomínio, o banner aparece para todos.',
            'fields' => [
                'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'span' => 6, 'list' => true, 'hint' => 'Vazio: todos os condomínios'],
                'title' => ['label' => 'Título', 'type' => 'text', 'required' => true, 'max' => 80, 'span' => 6, 'list' => true, 'search' => true, 'plain' => true],
                'message' => ['label' => 'Texto', 'type' => 'longtext', 'required' => true, 'max' => 500, 'span' => 12, 'plain' => true],
                'starts_on' => ['label' => 'Início', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'ends_on' => ['label' => 'Fim', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true, 'after' => 'starts_on'],
                'position' => ['label' => 'Ordem', 'type' => 'int', 'span' => 3, 'hint' => 'Menor aparece primeiro'],
            ],
            'title' => 'title',
            'order' => 'starts_on',
        ];
        $definitions['taxes'] = [
            'page' => 'AP-164', 'table' => 'erp_taxes', 'route' => '/configuracoes/imposto',
            'api' => 'taxes', 'permission' => 'erp.settings', 'label' => 'Impostos', 'group' => 'configuracoes',
            'entity' => 'imposto', 'gender' => 'o', 'scope' => 'optional',
            'lead' => 'Alíquotas de retenção para conferir as notas de serviço. Sem condomínio, vale para todos. Não calcula nem lança sozinho.',
            'fields' => [
                'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'span' => 6, 'list' => true, 'hint' => 'Vazio: padrão da Connect'],
                'kind' => ['label' => 'Imposto', 'type' => 'select', 'required' => true, 'span' => 6, 'list' => true, 'filter' => true, 'options' => [
                    'iss' => 'ISS', 'irrf' => 'IRRF', 'inss' => 'INSS', 'pis_cofins_csll' => 'PIS/COFINS/CSLL', 'outro' => 'Outro',
                ]],
                'name' => ['label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 80, 'span' => 6, 'list' => true, 'search' => true],
                'rate' => ['label' => 'Alíquota (%)', 'type' => 'percent', 'required' => true, 'span' => 3, 'list' => true],
                'applies_to' => ['label' => 'Aplica-se a', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'options' => [
                    'servicos' => 'Serviços', 'materiais' => 'Materiais', 'todos' => 'Serviços e materiais',
                ]],
                'notes' => ['label' => 'Observações', 'type' => 'longtext', 'max' => 2000, 'span' => 12],
            ],
            'unique' => [['fields' => ['condominium_id', 'kind', 'name'], 'nullable' => ['condominium_id'], 'message' => 'Já existe este imposto com esse nome aqui.']],
            'title' => 'name',
            'order' => 'name',
        ];

        // Leituras e consumo (AP-041 e AP-043, ADR 0045). As leituras (AP-042) têm serviço próprio
        // (MeterReadings): o consumo e o valor dependem da leitura anterior e das faixas vigentes.
        $meterKinds = ['agua' => 'Água', 'gas' => 'Gás', 'energia' => 'Energia'];
        $definitions['meters'] = [
            'page' => 'AP-041', 'table' => 'erp_meters', 'route' => '/operacional/relogios',
            'api' => 'meters', 'permission' => 'erp.meters', 'label' => 'Relógios',
            'entity' => 'relógio', 'gender' => 'o', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Medidores de água, gás e energia de cada unidade. A leitura inicial é a base da primeira leitura.',
            'fields' => [
                'condominium_id' => $condo,
                'unit_id' => ['label' => 'Unidade', 'required' => true, 'list' => true] + $unit(6),
                'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true, 'options' => $meterKinds],
                'number' => ['label' => 'Número do medidor', 'type' => 'text', 'required' => true, 'max' => 40, 'span' => 4, 'list' => true, 'search' => true],
                'installed_on' => ['label' => 'Instalado em', 'type' => 'date', 'span' => 4, 'list' => true],
                'initial_reading' => ['label' => 'Leitura inicial', 'type' => 'decimal', 'scale' => 3, 'min' => 0, 'max_value' => 999999999.999, 'span' => 4, 'hint' => 'Vazio = 0'],
                'notes' => $notesField,
            ],
            'unique' => [['fields' => ['condominium_id', 'kind', 'number'], 'message' => 'Já existe um relógio deste tipo com este número no condomínio.'],
                // ADR 0792 (Djalma: "não pode cobrar dobrado"): um relógio ativo por unidade e tipo. Troca = inativar o antigo.
                ['fields' => ['unit_id', 'kind'], 'where' => "status = 'active'",
                    'message' => 'Esta unidade já tem um relógio ativo deste tipo. Para trocar o relógio, inative o antigo antes (assim a unidade não é cobrada duas vezes).']],
            'title' => 'number',
            'order' => 'number',
        ];
        $definitions['tariffs'] = [
            'page' => 'AP-043', 'table' => 'erp_tariffs', 'route' => '/operacional/tarifas',
            'api' => 'tariffs', 'permission' => 'erp.tariffs', 'label' => 'Tarifas',
            'entity' => 'faixa de tarifa', 'gender' => 'a', 'scope' => 'optional', 'group' => 'operacional',
            'lead' => 'Tarifa fixa e faixas progressivas por tipo e vigência, como na conta da Copasa: escolha a faixa pronta (0 a 5, 5 a 10...) e informe só o valor. '
                . 'A tarifa fixa é cobrada todo mês, mesmo sem consumo, e as faixas somam por cima. Sem condomínio, vale o padrão da Connect; a tarifa do condomínio substitui o padrão.',
            // Faixa pronta (ADR 0787): preenche De, Até e o nome antes de validar.
            'prepare' => [\Source\Services\Erp\MeterReadings::class, 'applyBand'],
            'fields' => [
                'condominium_id' => ['label' => 'Condomínio', 'type' => 'condominium', 'span' => 6, 'list' => true, 'hint' => 'Vazio: tarifa padrão da Connect'],
                'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true, 'options' => $meterKinds],
                'band' => ['label' => 'Faixa (m³ ou kWh)', 'type' => 'select', 'span' => 3, 'list' => true, 'filter' => true,
                    'options' => array_map(static fn (array $b): string => $b[0], \Source\Services\Erp\MeterReadings::bandPresets()),
                    'hint' => 'Marque a faixa e informe só o valor. "Outra": digite De e Até'],
                'name' => ['label' => 'Nome', 'type' => 'text', 'max' => 80, 'span' => 3, 'list' => true, 'search' => true, 'hint' => 'Vazio: o nome da faixa'],
                'from_amount' => ['label' => 'De (m³ ou kWh)', 'type' => 'decimal', 'scale' => 3, 'min' => 0, 'max_value' => 999999999.999, 'span' => 3, 'list' => true,
                    'hint' => 'Só em "Outra". Pode ser o "Até" da faixa anterior (10) ou o número seguinte (10,001): os dois cobram igual'],
                'to_amount' => ['label' => 'Até', 'type' => 'decimal', 'scale' => 3, 'min' => 0, 'max_value' => 999999999.999, 'span' => 3, 'list' => true, 'not_below' => 'from_amount', 'hint' => 'Só em "Outra". Vazio = sem limite'],
                'price_cents' => ['label' => 'Valor por m³ (ou kWh); na tarifa fixa, o valor do mês', 'type' => 'money', 'required' => true, 'positive' => true, 'span' => 3, 'list' => true],
                'valid_from' => ['label' => 'Vigência a partir de', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'notes' => $notesField,
            ],
            'title' => 'name',
            'order' => 'kind',
        ];

        // Documentos operacionais (AP-126 a AP-129, ADR 0050). 'attachment' = campo com o ID de um
        // arquivo do Disco Virtual (ADR 0047), conferido no RegistryService: existe e é do mesmo condomínio.
        $attachment = static fn (string $label, bool $required = false): array => ['label' => $label, 'type' => 'int', 'min' => 1, 'required' => $required,
            'span' => 4, 'hint' => 'Nº do arquivo no Disco Virtual (Documentos › Disco Virtual)'];
        $entryRef = ['label' => 'Lançamento', 'type' => 'ref', 'span' => 6, 'ref' => 'entries', 'ref_label' => ['description', 'due_on'],
            'ref_message' => 'Escolha um lançamento válido deste condomínio.'];
        $definitions['delivery_notices'] = [
            'page' => 'AP-126', 'table' => 'erp_delivery_notices', 'route' => '/documentos/avisos-de-recebimento',
            'api' => 'delivery-notices', 'permission' => 'erp.delivery_notices', 'label' => 'Avisos de recebimento',
            'entity' => 'aviso de recebimento', 'gender' => 'o', 'scope' => 'required', 'group' => 'documentos',
            'lead' => 'Correspondências com aviso de recebimento (AR): envio, entrega ou devolução, com o comprovante.',
            'status' => ['active' => 'Em trânsito', 'delivered' => 'Entregue', 'returned' => 'Devolvido'],
            'fields' => [
                'condominium_id' => $condo,
                'unit_id' => ['label' => 'Unidade', 'list' => true] + $unit(6),
                'recipient' => ['label' => 'Destinatário', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'tracking_code' => ['label' => 'Código de rastreio', 'type' => 'text', 'required' => true, 'max' => 40, 'span' => 3, 'list' => true, 'search' => true],
                'subject' => ['label' => 'Assunto', 'type' => 'text', 'max' => 160, 'span' => 9, 'search' => true, 'hint' => 'Ex.: notificação de multa'],
                'sent_on' => ['label' => 'Enviado em', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'delivered_on' => ['label' => 'Entregue em', 'type' => 'date', 'span' => 3, 'after' => 'sent_on'],
                'document_id' => $attachment('Comprovante (AR)'),
                'notes' => $notesField,
            ],
            'attachment' => 'document_id',
            'title' => 'recipient',
            'order' => 'sent_on',
        ];
        $definitions['check_copies'] = [
            'page' => 'AP-127', 'table' => 'erp_check_copies', 'route' => '/documentos/copias-de-cheques',
            'api' => 'check-copies', 'permission' => 'erp.check_copies', 'label' => 'Cópias de cheques',
            'entity' => 'cópia de cheque', 'gender' => 'a', 'scope' => 'required', 'group' => 'documentos',
            'lead' => 'Cheques emitidos pelo condomínio, com a imagem guardada no Disco Virtual.',
            'status' => ['active' => 'Emitido', 'inactive' => 'Cancelado'],
            'fields' => [
                'condominium_id' => $condo,
                'bank_account_id' => ['label' => 'Conta bancária', 'type' => 'ref', 'required' => true, 'span' => 6, 'list' => true, 'ref' => 'bank_accounts',
                    'ref_label' => ['name', 'bank_code', 'account_number'], 'ref_message' => 'Escolha uma conta bancária ativa deste condomínio.'],
                'check_number' => ['label' => 'Número do cheque', 'type' => 'int', 'required' => true, 'min' => 1, 'span' => 3, 'list' => true, 'search' => true],
                'issued_on' => ['label' => 'Data', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'payee' => ['label' => 'Favorecido', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'amount_cents' => ['label' => 'Valor', 'type' => 'money', 'required' => true, 'positive' => true, 'span' => 3, 'list' => true],
                'document_id' => $attachment('Imagem do cheque', true),
                'entry_id' => $entryRef,
                'notes' => $notesField,
            ],
            'unique' => [['fields' => ['condominium_id', 'bank_account_id', 'check_number'], 'message' => 'Este cheque já está registrado nesta conta.']],
            'attachment' => 'document_id',
            'title' => 'payee',
            'order' => 'issued_on',
        ];
        $definitions['commitments'] = [
            'page' => 'AP-128', 'table' => 'erp_commitments', 'route' => '/documentos/empenhos',
            'api' => 'commitments', 'permission' => 'erp.commitments', 'label' => 'Empenhos',
            'entity' => 'empenho', 'gender' => 'o', 'scope' => 'required', 'group' => 'documentos',
            'lead' => 'Despesas reservadas antes do pagamento. Liquide informando a data e, se houver, o lançamento.',
            'status' => ['active' => 'Empenhado', 'settled' => 'Liquidado', 'inactive' => 'Cancelado'],
            'fields' => [
                'condominium_id' => $condo,
                'supplier_id' => ['label' => 'Fornecedor', 'type' => 'ref', 'span' => 6, 'list' => true, 'ref' => 'suppliers', 'ref_label' => ['legal_name'],
                    'ref_message' => 'Escolha um fornecedor ativo.'],
                'description' => ['label' => 'Descrição', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                'amount_cents' => ['label' => 'Valor', 'type' => 'money', 'required' => true, 'positive' => true, 'span' => 4, 'list' => true],
                'committed_on' => ['label' => 'Empenhado em', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'settled_on' => ['label' => 'Liquidado em', 'type' => 'date', 'span' => 3, 'after' => 'committed_on'],
                'entry_id' => $entryRef,
                'document_id' => $attachment('Documento (nota, contrato)'),
                'notes' => $notesField,
            ],
            'attachment' => 'document_id',
            'title' => 'description',
            'order' => 'committed_on',
        ];
        $definitions['pouches'] = [
            'page' => 'AP-129', 'table' => 'erp_pouches', 'route' => '/documentos/malotes',
            'api' => 'pouches', 'permission' => 'erp.pouches', 'label' => 'Malotes',
            'entity' => 'malote', 'gender' => 'o', 'scope' => 'required', 'group' => 'documentos',
            'lead' => 'Malotes de documentos entre o condomínio e a administradora: envio, recebimento e conferência.',
            'status' => ['active' => 'Enviado', 'received' => 'Recebido', 'checked' => 'Conferido'],
            'fields' => [
                'condominium_id' => $condo,
                'sent_on' => ['label' => 'Enviado em', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'courier' => ['label' => 'Portador', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'documents_count' => ['label' => 'Documentos', 'type' => 'int', 'required' => true, 'min' => 1, 'max_value' => 9999, 'span' => 3, 'list' => true],
                'contents' => ['label' => 'Conteúdo', 'type' => 'longtext', 'required' => true, 'max' => 4000, 'span' => 12, 'search' => true, 'hint' => 'Um documento por linha'],
                'received_on' => ['label' => 'Recebido em', 'type' => 'date', 'span' => 3, 'after' => 'sent_on'],
                'checked_on' => ['label' => 'Conferido em', 'type' => 'date', 'span' => 3, 'after' => 'received_on'],
                'document_id' => $attachment('Protocolo'),
                'notes' => $notesField,
            ],
            'requires' => [['field' => 'received_on', 'when' => 'checked_on', 'message' => 'Informe quando o malote foi recebido antes de conferir.']],
            'attachment' => 'document_id',
            'title' => 'courier',
            'order' => 'sent_on',
        ];

        // Operacional (AP-110 a AP-121, ADR 0051). Reservas e lista de espera sobre as áreas comuns
        // (AP-008); fornecedor e anexo do Disco Virtual em manutenções, seguros e contratos.
        $supplierRef = ['label' => 'Fornecedor', 'type' => 'ref', 'span' => 6, 'list' => true, 'ref' => 'suppliers', 'ref_label' => ['legal_name'],
            'ref_message' => 'Escolha um fornecedor ativo.'];
        $areaRef = ['label' => 'Área comum', 'type' => 'ref', 'required' => true, 'span' => 6, 'list' => true, 'ref' => 'common_areas', 'ref_label' => ['name'],
            'ref_message' => 'Escolha uma área comum ativa deste condomínio.'];
        $definitions['maintenances'] = [
            'page' => 'AP-110', 'table' => 'erp_maintenances', 'route' => '/operacional/manutencoes',
            'api' => 'maintenances', 'permission' => 'erp.maintenances', 'label' => 'Manutenções',
            'entity' => 'manutenção', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Manutenções preventivas e corretivas: serviço, fornecedor, data prevista, periodicidade e conclusão.',
            'status' => ['active' => 'Agendada', 'running' => 'Em execução', 'done' => 'Concluída', 'inactive' => 'Cancelada'],
            'fields' => [
                'condominium_id' => $condo,
                'service' => ['label' => 'Serviço', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'supplier_id' => $supplierRef,
                'planned_on' => ['label' => 'Data prevista', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'frequency' => ['label' => 'Periodicidade', 'type' => 'select', 'required' => true, 'span' => 3, 'list' => true, 'filter' => true,
                    'options' => ['unica' => 'Única', 'mensal' => 'Mensal', 'trimestral' => 'Trimestral', 'semestral' => 'Semestral', 'anual' => 'Anual']],
                'done_on' => ['label' => 'Concluída em', 'type' => 'date', 'span' => 3],
                'document_id' => $attachment('Documento (laudo, nota)'),
                'description' => ['label' => 'Descrição', 'type' => 'longtext', 'max' => 4000, 'span' => 12],
            ],
            'attachment' => 'document_id',
            'title' => 'service',
            'order' => 'planned_on',
        ];
        $definitions['occurrences'] = [
            'page' => 'AP-112', 'table' => 'erp_occurrences', 'route' => '/operacional/ocorrencias',
            'api' => 'occurrences', 'permission' => 'erp.occurrences', 'label' => 'Ocorrências',
            'entity' => 'ocorrência', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Ocorrências do condomínio (barulho, vazamento, dano). Toda ocorrência já nasce como chamado no SAC: o atendimento e a situação ficam no chamado, em Chamados.',
            'status' => ['active' => 'Aberta', 'running' => 'Em andamento', 'done' => 'Resolvida'],
            'fields' => [
                'condominium_id' => $condo,
                'unit_id' => ['label' => 'Unidade', 'list' => true] + $unit(6),
                'subject' => ['label' => 'Assunto', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 8, 'list' => true, 'search' => true],
                'priority' => ['label' => 'Prioridade', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true,
                    'options' => ['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta']],
                'occurred_on' => ['label' => 'Data', 'type' => 'date', 'required' => true, 'span' => 4, 'list' => true],
                'document_id' => $attachment('Foto ou documento'),
                'description' => ['label' => 'Descrição', 'type' => 'longtext', 'required' => true, 'max' => 4000, 'span' => 12],
            ],
            // Chamado do Help Desk gravado por Occurrences::openForNew ao criar (ADR 0305) ou openTicket (ADR 0034/0051), só leitura aqui.
            'computed' => ['ticket_id'],
            'helpdesk_ticket' => true,
            'attachment' => 'document_id',
            'title' => 'subject',
            'order' => 'occurred_on',
        ];
        $definitions['reservations'] = [
            'page' => 'AP-113', 'table' => 'erp_reservations', 'route' => '/operacional/reservas-areas-comuns',
            'api' => 'reservations', 'permission' => 'erp.reservations', 'label' => 'Reservas de áreas comuns',
            'entity' => 'reserva', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Reservas pelas regras de cada área comum: antecedência, horário, taxa e aprovação. Aguardando aprovação = Agendamentos Pendentes.',
            'status' => ['active' => 'Aguardando aprovação', 'confirmed' => 'Confirmada', 'inactive' => 'Cancelada'],
            'fields' => [
                'condominium_id' => $condo,
                'common_area_id' => $areaRef,
                'unit_id' => ['label' => 'Unidade', 'required' => true, 'list' => true] + $unit(6),
                'resident_name' => ['label' => 'Morador', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'reserved_on' => ['label' => 'Data', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'starts_time' => ['label' => 'Das', 'type' => 'time', 'span' => 2],
                'ends_time' => ['label' => 'Até', 'type' => 'time', 'span' => 2, 'not_below' => 'starts_time'],
                'fee_cents' => ['label' => 'Taxa', 'type' => 'money', 'span' => 3, 'list' => true, 'hint' => 'Vazio = taxa da área'],
                'notes' => $notesField,
            ],
            'reservation' => ['area' => 'common_area_id', 'date' => 'reserved_on', 'start' => 'starts_time', 'end' => 'ends_time', 'fee' => 'fee_cents'],
            'no_overlap' => [['per' => ['common_area_id', 'reserved_on'], 'start' => 'starts_time', 'end' => 'ends_time', 'ignore_status' => ['inactive'],
                'message' => 'A área já está reservada neste horário.']],
            // Aprovação (aguardando → confirmada) avisa a unidade pela outbox (ADR 0056).
            'notify' => ['event' => 'reservation.approved', 'from' => ['active'], 'to' => 'confirmed', 'payload' => [
                'unit_id' => 'unit_id', 'common_area_id' => 'common_area_id', 'reserved_on' => 'date', 'starts_time' => 'starts', 'ends_time' => 'ends', 'fee_cents' => 'fee_cents',
            ]],
            'title' => 'resident_name',
            'order' => 'reserved_on',
        ];
        $definitions['waitlist'] = [
            'page' => 'AP-115', 'table' => 'erp_waitlist', 'route' => '/operacional/lista-de-espera',
            'api' => 'waitlist', 'permission' => 'erp.reservations', 'label' => 'Lista de espera',
            'entity' => 'inscrição', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Quem quer uma área comum numa data já reservada. A posição é a ordem de inscrição.',
            'status' => ['active' => 'Aguardando', 'served' => 'Atendida', 'inactive' => 'Desistiu'],
            'fields' => [
                'condominium_id' => $condo,
                'common_area_id' => $areaRef,
                'unit_id' => ['label' => 'Unidade', 'required' => true, 'list' => true] + $unit(6),
                'resident_name' => ['label' => 'Morador', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'desired_on' => ['label' => 'Data desejada', 'type' => 'date', 'required' => true, 'span' => 3, 'list' => true],
                'notes' => $notesField,
            ],
            'unique' => [['fields' => ['common_area_id', 'desired_on', 'unit_id'], 'message' => 'A unidade já está na lista de espera desta área nesta data.']],
            'title' => 'resident_name',
            'order' => 'desired_on',
        ];
        $definitions['insurances'] = [
            'page' => 'AP-118', 'table' => 'erp_insurances', 'route' => '/operacional/seguros',
            'api' => 'insurances', 'permission' => 'erp.insurances', 'label' => 'Seguros',
            'entity' => 'apólice', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Apólices do condomínio: seguradora, vigência, prêmio, cobertura e a apólice em PDF no Disco Virtual.',
            'status' => ['active' => 'Vigente', 'inactive' => 'Cancelada'],
            'fields' => [
                'condominium_id' => $condo,
                'supplier_id' => ['label' => 'Corretora ou seguradora (fornecedor)'] + $supplierRef,
                'insurer' => ['label' => 'Seguradora', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'policy_number' => ['label' => 'Apólice', 'type' => 'text', 'required' => true, 'max' => 60, 'span' => 4, 'list' => true, 'search' => true],
                'starts_on' => ['label' => 'Início da vigência', 'type' => 'date', 'required' => true, 'span' => 4],
                'ends_on' => ['label' => 'Fim da vigência', 'type' => 'date', 'required' => true, 'span' => 4, 'list' => true, 'after' => 'starts_on'],
                'premium_cents' => ['label' => 'Prêmio', 'type' => 'money', 'span' => 4, 'list' => true],
                'coverage_cents' => ['label' => 'Cobertura', 'type' => 'money', 'span' => 4],
                'document_id' => $attachment('Apólice (PDF)'),
                'notes' => $notesField,
            ],
            'unique' => [['fields' => ['condominium_id', 'policy_number'], 'message' => 'Esta apólice já está cadastrada neste condomínio.']],
            'attachment' => 'document_id',
            'title' => 'policy_number',
            'order' => 'ends_on',
        ];
        $definitions['contracts'] = [
            'page' => 'AP-119', 'table' => 'erp_contracts', 'route' => '/operacional/contratos',
            'api' => 'contracts', 'permission' => 'erp.contracts', 'label' => 'Contratos',
            'entity' => 'contrato', 'gender' => 'o', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Contratos com fornecedores: objeto, vigência, valor mensal, reajuste e o contrato assinado no Disco Virtual.',
            'status' => ['active' => 'Vigente', 'ended' => 'Encerrado', 'inactive' => 'Cancelado'],
            'fields' => [
                'condominium_id' => $condo,
                'supplier_id' => ['required' => true] + $supplierRef,
                'object' => ['label' => 'Objeto', 'type' => 'text', 'required' => true, 'max' => 255, 'span' => 12, 'list' => true, 'search' => true],
                'starts_on' => ['label' => 'Início', 'type' => 'date', 'required' => true, 'span' => 4],
                'ends_on' => ['label' => 'Fim', 'type' => 'date', 'span' => 4, 'list' => true, 'after' => 'starts_on', 'hint' => 'Vazio = prazo indeterminado'],
                'monthly_cents' => ['label' => 'Valor mensal', 'type' => 'money', 'required' => true, 'positive' => true, 'span' => 4, 'list' => true],
                'readjustment' => ['label' => 'Reajuste', 'type' => 'select', 'required' => true, 'span' => 6, 'options' => ['ipca' => 'IPCA', 'igpm' => 'IGP-M', 'nenhum' => 'Sem reajuste']],
                'document_id' => $attachment('Contrato assinado'),
                'notes' => $notesField,
            ],
            'attachment' => 'document_id',
            'title' => 'object',
            'order' => 'starts_on',
        ];
        $definitions['moves'] = [
            'page' => 'AP-120', 'table' => 'erp_moves', 'route' => '/operacional/agendamentos',
            'api' => 'moves', 'permission' => 'erp.moves', 'label' => 'Agendamentos de mudança',
            'entity' => 'agendamento', 'gender' => 'o', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Mudanças de entrada e saída por período. Um agendamento por período e dia em cada condomínio.',
            'status' => ['active' => 'Agendada', 'done' => 'Realizada', 'inactive' => 'Cancelada'],
            'fields' => [
                'condominium_id' => $condo,
                'unit_id' => ['label' => 'Unidade', 'required' => true, 'list' => true] + $unit(6),
                'resident_name' => ['label' => 'Morador', 'type' => 'text', 'required' => true, 'max' => 160, 'span' => 6, 'list' => true, 'search' => true],
                'kind' => ['label' => 'Tipo', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'filter' => true, 'options' => ['entrada' => 'Entrada', 'saida' => 'Saída']],
                'scheduled_on' => ['label' => 'Data', 'type' => 'date', 'required' => true, 'span' => 4, 'list' => true],
                'period' => ['label' => 'Período', 'type' => 'select', 'required' => true, 'span' => 4, 'list' => true, 'options' => ['manha' => 'Manhã', 'tarde' => 'Tarde']],
                'notes' => $notesField,
            ],
            'no_overlap' => [['per' => ['condominium_id', 'scheduled_on', 'period'], 'ignore_status' => ['inactive'],
                'message' => 'Já há mudança agendada neste período deste dia.']],
            'title' => 'resident_name',
            'order' => 'scheduled_on',
        ];
        $definitions['move_settings'] = [
            'page' => 'AP-121', 'table' => 'erp_move_settings', 'route' => '/operacional/configuracoes',
            'api' => 'move-settings', 'permission' => 'erp.moves', 'label' => 'Configurações de mudança',
            'entity' => 'configuração', 'gender' => 'a', 'scope' => 'required', 'group' => 'operacional',
            'lead' => 'Regras de mudança de cada condomínio: dias, horário, antecedência mínima e taxa.',
            'fields' => [
                'condominium_id' => $condo,
                'allowed_days' => ['label' => 'Dias permitidos', 'type' => 'text', 'required' => true, 'max' => 80, 'span' => 6, 'list' => true, 'hint' => 'Ex.: segunda a sábado'],
                'hours' => ['label' => 'Horário', 'type' => 'text', 'max' => 80, 'span' => 4, 'list' => true, 'hint' => 'Ex.: 8h às 17h'],
                'min_advance_days' => ['label' => 'Antecedência mínima (dias)', 'type' => 'int', 'min' => 0, 'max_value' => 365, 'span' => 4, 'list' => true],
                'fee_cents' => ['label' => 'Taxa', 'type' => 'money', 'span' => 4, 'list' => true],
                'notes' => $notesField,
            ],
            'unique' => [['fields' => ['condominium_id'], 'message' => 'Este condomínio já tem configuração de mudança.']],
            'title' => 'allowed_days',
            'order' => 'allowed_days',
        ];

        foreach ($definitions as $slug => &$definition) {
            $definition['slug'] = $slug;
            $definition['group'] ??= 'cadastros';
            $definition['status'] ??= self::STATUS;
            $definition['title'] ??= $definition['order'];
            $definition['order_sql'] ??= "t.`{$definition['order']}`";
            $definition['unique'] ??= [];
            $definition['requires'] ??= [];
            $definition['single_active'] ??= [];
            foreach ($definition['fields'] as $name => &$field) {
                $field += ['name' => $name, 'required' => false, 'span' => 6, 'list' => false, 'search' => false, 'filter' => false, 'options' => [], 'hint' => null];
            }
            unset($field);
        }
        unset($definition);
        return $definitions;
    }
}
