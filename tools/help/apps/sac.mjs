/* Dados fictícios do app Connect SAC para os prints da Central de Ajuda (ADR 0714). */
import { condominios, entrar, equipe, quando, sessao } from './comum.mjs';

const [serra, pampulha, mangabeiras, sereno] = condominios;
const pessoa = (name, phone, email = null) => ({ user_id: null, name, email, phone });

const chamados = [
  { id: 301, protocol: 'SAC202611290004', subject: 'Vazamento no teto da garagem', message: 'Está pingando água perto da vaga 12 desde ontem à noite.', origin: 'whatsapp', category: 'Manutenção', priority: 'high', status: 'in_progress', condominium: { id: serra.id, name: serra.name }, unit: { id: 1104, label: 'Bloco A · Apto 104' }, requester: pessoa('Lúcia Andrade', '(31) 90000-1104', 'lucia.andrade@exemplo.com.br'), assigned_to: { id: 7, name: 'Paula Teixeira' }, due_at: quando(-180), created_at: quando(55), updated_at: quando(12), team: 'Manutenção', tags: null, occurrence_id: null, late: false },
  { id: 302, protocol: 'SAC202611280019', subject: '2ª via do boleto de novembro', message: 'Não recebi o boleto deste mês.', origin: 'app', category: 'Financeiro', priority: 'medium', status: 'open', condominium: { id: pampulha.id, name: pampulha.name }, unit: { id: 2301, label: 'Apto 301' }, requester: pessoa('Rafael Moura', '(31) 90000-2301', 'rafael.moura@exemplo.com.br'), assigned_to: null, due_at: quando(60), created_at: quando(1250), updated_at: quando(1250), team: 'Financeiro', tags: null, occurrence_id: null, late: true },
  { id: 303, protocol: 'OCO202611290002', subject: 'Barulho depois das 22h no 502', message: 'Som alto todos os dias depois das 22h.', origin: 'portaria', category: 'Ocorrência', priority: 'medium', status: 'open', condominium: { id: mangabeiras.id, name: mangabeiras.name }, unit: { id: 3402, label: 'Torre 1 · Apto 402' }, requester: pessoa('Portaria (Sr. Geraldo)', null), assigned_to: null, due_at: quando(-600), created_at: quando(130), updated_at: quando(130), team: null, tags: null, occurrence_id: 88, late: false },
  { id: 304, protocol: 'SAC202611270011', subject: 'Reserva do salão de festas para 12/12', message: 'Quero confirmar se a reserva foi aprovada.', origin: 'site', category: 'Reservas', priority: 'low', status: 'waiting_customer', condominium: { id: sereno.id, name: sereno.name }, unit: { id: 4203, label: 'Casa 23' }, requester: pessoa('Helena Duarte', '(31) 90000-4203', 'helena.duarte@exemplo.com.br'), assigned_to: { id: 7, name: 'Paula Teixeira' }, due_at: quando(-1440), created_at: quando(2900), updated_at: quando(300), team: null, tags: null, occurrence_id: null, late: false },
  { id: 305, protocol: 'SAC202611290001', subject: 'Interfone da portaria sem som', message: 'O interfone não chama a portaria.', origin: 'telefone', category: 'Manutenção', priority: 'urgent', status: 'open', condominium: { id: serra.id, name: serra.name }, unit: null, requester: pessoa('Síndico Marcos Vieira', '(31) 90000-0011'), assigned_to: { id: 7, name: 'Paula Teixeira' }, due_at: quando(20), created_at: quando(250), updated_at: quando(250), team: 'Manutenção', tags: null, occurrence_id: null, late: true },
];

function lista(view, q, status) {
  let list = chamados;
  if (view === 'mine') list = list.filter((t) => t.assigned_to?.id === 7 && !['resolved', 'closed'].includes(t.status));
  if (view === 'unassigned') list = list.filter((t) => !t.assigned_to);
  if (view === 'overdue') list = list.filter((t) => t.late);
  if (q) list = list.filter((t) => (t.subject + t.protocol).toLowerCase().includes(q.toLowerCase()));
  if (status) list = list.filter((t) => t.status === status);
  return { __raw: { data: list, meta: { view, next: null } } };
}

export default {
  start: '/login',
  login: (page) => entrar(page),
  routes: [
    ['POST /team/app-sessions', () => sessao()],
    ['GET /team/me', equipe],
    [/^(POST|DELETE) \/team\/push-devices$/, { ok: true }],
    ['GET /sac/summary', { mine_open: 3, mine_overdue: 1, unassigned: 2, overdue: 2, due_today: 3, open_total: 5, can_attend: true }],
    ['GET /sac/options', {
      statuses: [{ value: 'open', label: 'Aberto' }, { value: 'in_progress', label: 'Em atendimento' }, { value: 'waiting_customer', label: 'Aguardando cliente' }, { value: 'resolved', label: 'Resolvido' }, { value: 'closed', label: 'Fechado' }],
      priorities: [{ value: 'low', label: 'Baixa' }, { value: 'medium', label: 'Média' }, { value: 'high', label: 'Alta' }, { value: 'urgent', label: 'Urgente' }],
      teams: ['Financeiro', 'Manutenção', 'Atendimento'],
      agents: [{ id: 7, name: 'Paula Teixeira' }, { id: 8, name: 'Bruno Lacerda' }, { id: 9, name: 'Camila Rezende' }],
      templates: [{ id: 1, title: 'Boleto reenviado', body: 'Olá! Reenviamos o boleto para o seu e-mail.' }],
      condominiums: condominios.map(({ id, name }) => ({ id, name })),
      channels: [{ value: 'telefone', label: 'Telefone' }, { value: 'whatsapp', label: 'WhatsApp' }, { value: 'presencial', label: 'Presencial' }],
    }],
    ['GET /sac/tickets', ({ url }) => lista(url.searchParams.get('view') || 'mine', url.searchParams.get('q') || '', url.searchParams.get('status') || '')],
    ['GET /sac/presence', { public: true, open: true, hours: 'Segunda a sexta, das 8h às 18h', shown: true, online: ['Paula', 'Bruno'] }],
    ['POST /sac/presence', { public: true, open: true, hours: 'Segunda a sexta, das 8h às 18h', shown: true, online: ['Paula', 'Bruno'] }],
    ['GET /sac/units', [{ id: 1101, label: 'Bloco A · Apto 101' }, { id: 1104, label: 'Bloco A · Apto 104' }, { id: 1201, label: 'Bloco B · Apto 201' }]],
    ['GET /my-day', { date: '2026-11-29', summary: { commitments: 4, done: 1, to_schedule: 2, waiting: 1, overdue: 1 } }],
    [/^GET \/sac\/tickets\/\d+$/, ({ path }) => {
      const ticket = chamados.find((t) => String(t.id) === path.split('/').pop()) || chamados[0];
      return {
        ticket,
        messages: ticket.id !== 301 ? [] : [
          { id: 2, author: 'Paula Teixeira', from_team: true, message: 'Olá, Lúcia! O zelador já está indo ver de onde vem a água. Te aviso assim que tiver o retorno.', internal: false, created_at: quando(40), attachments: [] },
          { id: 3, author: 'Paula Teixeira', from_team: true, message: 'Zelador confirmou: cano da prumada do 204. Chamar a hidráulica de confiança do prédio.', internal: true, created_at: quando(12), attachments: [] },
        ],
        opening_attachments: [],
        facts: ticket.id !== 301 ? { first_response_at: null, work_seconds: 0, replies: 0, internal_notes: 0 } : { first_response_at: quando(40), work_seconds: 840, replies: 1, internal_notes: 1 },
        events: [],
        can_attend: true,
      };
    }],
  ],
};
