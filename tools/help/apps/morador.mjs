/* Dados fictícios do app Connect Morador para os prints da Central de Ajuda (ADR 0714). */
import { condominios, dia, entrar, quando, sessao } from './comum.mjs';

const [serra, pampulha] = condominios;
const features = ['boletos', 'accountability', 'announcements', 'reservations', 'occurrences', 'deliveries', 'visitors', 'documents', 'assemblies', 'household'];
const vinculo = (resident_id, condo, unit_id, unit_label, relationship, relationship_label) => ({ resident_id, name: 'Lúcia Andrade', relationship, relationship_label, condominium_id: condo.id, condominium_name: condo.name, unit_id, unit_label, features });
const principal = vinculo(501, serra, 1104, 'Bloco A · Apto 104', 'owner', 'Proprietária');
const outro = vinculo(502, pampulha, 2301, 'Apto 301', 'owner', 'Proprietária');

const linha = '23793.38128 60000.000003 00000.000400 1 98760000048750';
const cobranca = (id, status) => ({ id, status, digitable_line: linha, barcode: '23791987600000487503381260000000000000000040', pix_copy_paste: '00020126580014br.gov.bcb.pix0136exemplo-ficticio-pix5204000053039865406487.505802BR5925RESIDENCIAL SERRA DO CURRA6014BELO HORIZONTE62070503***6304ABCD', pdf_available: true });
const extrato = [
  { entry_id: 9012, description: 'Taxa condominial · dezembro/2026', competence: '2026-12', due_on: '2026-12-10', paid_on: null, amount_cents: 48750, situation: 'open', charge: cobranca(812, 'registered') },
  { entry_id: 9011, description: 'Taxa condominial · novembro/2026', competence: '2026-11', due_on: '2026-11-10', paid_on: '2026-11-09', amount_cents: 48750, situation: 'paid', charge: null },
  { entry_id: 9010, description: 'Fundo de obras · parcela 3 de 6', competence: '2026-11', due_on: '2026-11-10', paid_on: '2026-11-09', amount_cents: 9500, situation: 'paid', charge: null },
  { entry_id: 9009, description: 'Taxa condominial · outubro/2026', competence: '2026-10', due_on: '2026-10-10', paid_on: '2026-10-08', amount_cents: 48750, situation: 'paid', charge: null },
];
const areas = [
  { id: 31, name: 'Salão de festas', booking_mode: 'day', capacity: 80, fee_cents: 15000, min_advance_days: 2, max_advance_days: 90, opening_time: '10:00', closing_time: '23:00', rules: 'Som até as 22h. Entrega das chaves na portaria.' },
  { id: 32, name: 'Churrasqueira da cobertura', booking_mode: 'period', capacity: 25, fee_cents: 8000, min_advance_days: 1, max_advance_days: 60, opening_time: '11:00', closing_time: '22:00', rules: 'Limpeza por conta de quem reservou.' },
  { id: 33, name: 'Quadra poliesportiva', booking_mode: 'slot', capacity: 14, fee_cents: null, min_advance_days: 0, max_advance_days: 15, opening_time: '07:00', closing_time: '22:00', rules: 'Até 2 horas por reserva.' },
];
const reservas = [
  { id: 71, area: 'Salão de festas', reserved_on: '2026-12-12', starts_time: '18:00', ends_time: '23:00', fee_cents: 15000, status: 'active' },
  { id: 70, area: 'Churrasqueira da cobertura', reserved_on: '2026-11-15', starts_time: '12:00', ends_time: '17:00', fee_cents: 8000, status: 'confirmed' },
];
const comunicados = [
  { id: 41, subject: 'Limpeza da caixa d’água em 05/12', body: 'Na sexta, 05/12, das 8h às 14h, a água será desligada para a limpeza semestral da caixa d’água, feita por empresa credenciada pela Copasa.', published_at: quando(1500) },
  { id: 40, subject: 'Manutenção dos elevadores', body: 'O elevador social do Bloco A fica parado na terça, 02/12, das 9h às 12h.', published_at: quando(4300) },
];
const assembleias = [{ id: 21, kind: 'ordinaria', mode: 'hibrida', title: 'Assembleia geral ordinária 2026', location: 'Salão de festas e on-line', first_call_at: '2026-12-15 19:00:00', second_call_at: '2026-12-15 19:30:00', status: 'convened' }];
const chamados = [
  { id: 611, number: 'SAC202611290004', subject: 'Vazamento no teto da garagem', status: 'in_progress', status_label: 'Em atendimento', priority: 'alta', created_at: quando(55), updated_at: quando(12), last_message_at: quando(40), occurrence_id: null, kind: 'chamado' },
  { id: 598, number: 'OCO202611240002', subject: 'Lâmpada queimada na escada do 3º andar', status: 'resolved', status_label: 'Resolvido', priority: 'baixa', created_at: quando(7300), updated_at: quando(5800), last_message_at: quando(5800), occurrence_id: 77, kind: 'ocorrencia' },
  { id: 587, number: 'SAC202611180009', subject: 'Cópia da ata da última assembleia', status: 'closed', status_label: 'Fechado', priority: 'media', created_at: quando(16000), updated_at: quando(15000), last_message_at: quando(15000), occurrence_id: null, kind: 'chamado' },
];

export default {
  start: '/login',
  login: (page) => entrar(page, 'lucia.andrade@exemplo.com.br'),
  state: { onboarding: true },
  routes: [
    ['POST /resident/app-sessions', () => sessao()],
    ['GET /resident/me', { user: { id: 901, name: 'Lúcia Andrade', email: 'lucia.andrade@exemplo.com.br' }, current: principal, links: [principal, outro] }],
    [/^POST \/resident\/push-token/, { ok: true }],
    ['GET /resident/onboarding', ({ state }) => ({ completed: state.options?.boasvindas !== 'sim', has_photo: false })],
    ['POST /resident/onboarding/complete', null],
    ['GET /resident/privacy', ({ state }) => ({ terms_version: '2026-11', privacy_version: '2026-11', accepted: state.options?.termos !== 'sim', accepted_at: '2026-11-20 10:00:00', marketing: false, terms_url: 'https://www.exemplo.com.br/termos-de-uso', privacy_url: 'https://www.exemplo.com.br/politica-de-privacidade', requests: { access: 'Quero uma cópia dos meus dados', correction: 'Corrigir um dado', deletion: 'Apagar meus dados' }, answer_days: 15 })],
    ['GET /resident/summary', { features, charges: { open_count: 1, open_cents: 48750, overdue_cents: 0, next_due_on: '2026-12-10' }, deliveries_waiting: 1, next_reservations: [reservas[0]], visits_today: 1, announcements: comunicados, assemblies: assembleias }],
    ['GET /resident/notifications', [
      { kind: 'delivery', title: 'Encomenda na portaria', detail: 'Mercado Livre · chegou hoje às 8h40', at: quando(32), path: '/encomendas', tone: 'info' },
      { kind: 'ticket', title: 'Resposta no chamado SAC202611290004', detail: 'Vazamento no teto da garagem', at: quando(40), path: '/chamados/611', tone: 'success' },
      { kind: 'announcement', title: 'Novo comunicado', detail: 'Limpeza da caixa d’água em 05/12', at: quando(1500), path: '/comunicados', tone: 'info' },
    ]],
    ['GET /resident/charges', { unit_label: 'Bloco A · Apto 104', from: '2026-06-01', to: '2026-12-31', as_of: dia(0), totals: { open_cents: 48750, overdue_cents: 0, paid_cents: 107000 }, lines: extrato }],
    ['GET /resident/accountability', [
      { id: 3, kind: 'monthly', competence: '2026-10', version: 1, generated_at: '2026-11-07 16:20:00', url: 'https://www.exemplo.com.br/prestacao/ficticio-outubro' },
      { id: 2, kind: 'monthly', competence: '2026-09', version: 1, generated_at: '2026-10-08 15:02:00', url: 'https://www.exemplo.com.br/prestacao/ficticio-setembro' },
      { id: 1, kind: 'monthly', competence: '2026-08', version: 2, generated_at: '2026-09-09 11:40:00', url: 'https://www.exemplo.com.br/prestacao/ficticio-agosto' },
    ]],
    ['GET /resident/announcements', comunicados],
    ['GET /resident/common-areas', areas],
    [/^GET \/resident\/common-areas\/\d+\/availability$/, ({ url }) => ({ area_id: 31, month: url.searchParams.get('month') || '2026-12', busy: [
      { date: '2026-12-05', starts_time: null, ends_time: null }, { date: '2026-12-06', starts_time: null, ends_time: null },
      { date: '2026-12-13', starts_time: '12:00', ends_time: '17:00' }, { date: '2026-12-20', starts_time: null, ends_time: null },
    ] })],
    ['GET /resident/reservations', { reservations: reservas, waitlist: [{ id: 5, area: 'Salão de festas', desired_on: '2026-12-31' }] }],
    ['GET /resident/occurrences', [{ id: 77, subject: 'Lâmpada queimada na escada do 3º andar', priority: 'baixa', occurred_on: '2026-11-24', description: 'Escada do Bloco A, entre o 3º e o 4º andar.', status: 'done', has_ticket: true }]],
    ['GET /resident/tickets', chamados],
    [/^GET \/resident\/tickets\/\d+$/, { ...chamados[0], messages: [
      { id: 1, author: 'morador', author_name: 'Lúcia Andrade', body: 'Está pingando água perto da vaga 12 desde ontem à noite.', created_at: quando(55), attachments: [] },
      { id: 2, author: 'equipe', author_name: 'Paula · Connect', body: 'Olá, Lúcia! O zelador já está indo ver de onde vem a água. Te aviso assim que tiver o retorno.', created_at: quando(40), attachments: [] },
    ] }],
    ['GET /resident/unit/residents', { __raw: { data: [
      { id: 1, name: 'Lúcia Andrade', relationship: 'owner', relationship_label: 'Proprietária', status: 'active', starts_on: '2019-03-01', ends_on: null, is_me: true, can_block: false },
      { id: 2, name: 'Pedro Andrade', relationship: 'resident', relationship_label: 'Morador', status: 'active', starts_on: '2019-03-01', ends_on: null, is_me: false, can_block: false },
      { id: 3, name: 'Júlia Andrade', relationship: 'resident', relationship_label: 'Moradora', status: 'active', starts_on: '2021-08-15', ends_on: null, is_me: false, can_block: false },
    ], meta: { can_add: ['resident', 'tenant'] } } }],
    ['GET /resident/certificates', [{ id: 4, as_of: '2026-11-20', result: 'clear', result_label: 'Sem débitos', total_cents: 0, verification_code: 'CND-7K4P-2Q9M', issued_at: '2026-11-20 15:10:00' }]],
    ['GET /resident/certificates/status', { blocked: false, message: null, overdue_count: 0, overdue_cents: 0, request: null }],
    ['GET /resident/deliveries', [
      { id: 91, recipient: 'Lúcia Andrade', carrier: 'Mercado Livre', tracking_code: 'MLB-FICTICIO-1', received_on: dia(0), received_time: '08:40', picked_up_on: null, picked_up_by: null, status: 'active' },
      { id: 90, recipient: 'Pedro Andrade', carrier: 'Correios', tracking_code: 'QB000000000BR', received_on: '2026-11-26', received_time: '14:05', picked_up_on: '2026-11-26', picked_up_by: 'Pedro Andrade', status: 'picked_up' },
    ]],
    ['GET /resident/visits', [{ id: 55, visitor_name: 'Marcos Pereira (eletricista)', visitor_document: null, expected_on: dia(0), expected_until: dia(0), notes: 'Troca do chuveiro', status: 'active' }]],
    ['GET /resident/documents', [
      { id: 12, folder: 'convencao', folder_label: 'Convenção e regimento', title: 'Regimento interno 2025', mime: 'application/pdf', size_bytes: 412000, uploaded_at: '2025-04-02 10:00:00' },
      { id: 13, folder: 'atas', folder_label: 'Atas', title: 'Ata da assembleia de 2025', mime: 'application/pdf', size_bytes: 268000, uploaded_at: '2025-12-20 18:00:00' },
      { id: 14, folder: 'seguros', folder_label: 'Seguros', title: 'Apólice do seguro do prédio', mime: 'application/pdf', size_bytes: 930000, uploaded_at: '2026-02-10 09:30:00' },
    ]],
    ['GET /resident/assemblies', assembleias],
    [/^GET \/resident\/assemblies\/\d+$/, { ...assembleias[0], minutes: null, items: [
      { position: 1, title: 'Prestação de contas de 2026', description: 'Aprovação das contas do ano.', status: 'pending', approved: null },
      { position: 2, title: 'Previsão orçamentária de 2027', description: 'Taxa condominial e fundo de reserva.', status: 'pending', approved: null },
      { position: 3, title: 'Pintura da fachada', description: 'Três orçamentos apresentados pelo síndico.', status: 'pending', approved: null },
    ] }],
    // Chave fictícia (base32 inventada), só para a tela de ligar em 3 passos (ADR 0834).
    ['GET /resident/2fa', { enabled: false, configured: true, required: false, recovery_remaining: 0, setup: { secret: 'JBSWY3DPEHPK3PXP', uri: 'otpauth://totp/Connect:lucia.andrade%40exemplo.com.br?secret=JBSWY3DPEHPK3PXP&issuer=Connect' } }],
    ['GET /resident/pets-vehicles', { can_manage: true, pets: [{ id: 1, name: 'Paçoca', species: 'Cachorro', size: 'Pequeno', breed: 'Vira-lata', vaccinated: true }], vehicles: [{ id: 1, plate: 'RTA-1B23', kind: 'Carro', model: 'Hatch prata', color: 'Prata', parking_spot: 'Vaga 12' }] }],
  ],
};
