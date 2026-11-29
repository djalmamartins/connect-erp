/* Dados fictícios do app Meu Dia para os prints da Central de Ajuda (ADR 0714). A agenda é da segunda, 30/11/2026. */
import { condominios, entrar, equipe, sessao } from './comum.mjs';

const [serra, pampulha, mangabeiras, sereno] = condominios;
const me = { ...equipe, can_inspect: true };
const hoje = '2026-11-30';
const ev = (id, title, start, end, type, type_label, condo, status = 'scheduled', extra = {}) => ({
  id, title, description: '', starts_at: `${hoje} ${start}:00`, ends_at: end ? `${hoje} ${end}:00` : null, start, end, minutes: 60, type, type_label, status,
  condominium_id: condo?.id ?? null, condominium: condo?.name ?? null, ticket_id: null, protocol: null, recurrence_id: null, repeat_label: null, ...extra,
});
const eventos = [
  ev(1, 'Conferir as leituras de água', '08:00', '09:00', 'task', 'Tarefa', serra, 'completed', { recurrence_id: 3, repeat_label: 'De 30 em 30 dias' }),
  ev(2, 'Visita de rotina', '09:30', '11:00', 'visit', 'Visita', mangabeiras),
  ev(3, 'Retornar a moradora sobre o vazamento', '11:30', '12:00', 'support', 'Atendimento', serra, 'scheduled', { ticket_id: 301, protocol: 'SAC202611290004' }),
  ev(4, 'Reunião com o síndico', '14:00', '15:00', 'meeting', 'Reunião', pampulha),
  ev(5, 'Enviar a prestação de contas de novembro', '16:00', null, 'deadline', 'Prazo', sereno),
];
const nomes = ['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'];
const faixa = Array.from({ length: 14 }, (_, i) => {
  const d = new Date(Date.UTC(2026, 10, 30 + i));
  const date = d.toISOString().slice(0, 10);
  return { date, weekday: nomes[(d.getUTCDay() + 6) % 7], day: d.getUTCDate(), count: date === hoje ? 5 : [0, 6].includes(d.getUTCDay()) ? 0 : 2, today: date === hoje, selected: date === hoje, overdue: 0 };
});
const chamado = (id, protocol, subject, condo, extra = {}) => ({ id, protocol, subject, priority: 'medium', priority_label: 'Média', tag: 'Financeiro', status: 'open', status_label: 'Aberto', category: 'Financeiro', due_at: `${hoje} 18:00:00`, due_on: hoje, overdue: false, due_today: true, condominium_id: condo.id, condominium: condo.name, ...extra });
const atrasadas = [
  { kind: 'event', id: 9, title: 'Pedir orçamento da pintura da fachada', due_on: '2026-11-26', days_late: 4, condominium_id: serra.id, condominium: serra.name, status: 'scheduled' },
];
const conta = { id: 71, source: 'condominium', condominium_id: serra.id, condominium: serra.name, description: 'Conta de água (Copasa)', supplier: 'Copasa', amount_cents: 384250, due_on: hoje, paid_on: null, payment_method: 'boleto', payment_label: 'Boleto', automatic: false, bank_account_id: null, debit_failed: false, debit_failed_note: null, recurring: true, amount_varies: true, above_average_pct: null, overdue: false, days_late: 0, status: 'due_today' };
const dia = {
  date: hoje, today: hoje, person: { id: 7, name: 'Paula Teixeira' },
  summary: { commitments: 5, commitment_minutes: 300, done: 1, to_schedule: 1, waiting: 1, overdue: 1, overdue_oldest: '2026-11-26', unassigned: 0, week_visits: 3, week_condominiums: 4, week_bills: { count: 2, open: 2, total_cents: 612000, open_cents: 612000, automatic: 1, failed: 0 } },
  week: faixa.slice(0, 7), strip: faixa, events: eventos, week_events: eventos,
  day_visits: [], day_deadlines: [chamado(302, 'SAC202611280019', '2ª via do boleto de novembro', pampulha)],
  to_schedule: [chamado(305, 'SAC202611290001', 'Interfone da portaria sem som', serra, { tag: 'Manutenção', category: 'Manutenção', priority: 'urgent', priority_label: 'Urgente' })],
  waiting: [chamado(304, 'SAC202611270011', 'Reserva do salão de festas para 12/12', sereno, { tag: 'Reservas', status: 'waiting_customer', status_label: 'Aguardando cliente' })],
  visits: [], deadlines: [{ id: 1, title: 'AVCB vence', date: '2026-12-10', days: 10, label: 'Vence em 10 dias', condominium_id: serra.id, condominium: serra.name }],
  overdue: atrasadas, unassigned: [], recurrences: [], bills: [conta], day_bills: [conta],
};
const linha = (c, status, status_label, extra = {}) => ({ condominium_id: c.id, condominium: c.name, address: c.address, status, status_label, done_at: null, inspection_id: null, open_inspection_id: null, visit: null, last_visit_at: '2026-11-12 10:00:00', days_since_last: 18, ...extra });
const ciclo = {
  period: { key: '2026-11-2', half: 2, start: '2026-11-16', end: '2026-11-30', label: '2ª quinzena de novembro', previous: '2026-11-1', next: '2026-12-1', closed: false, current: true, business_days_left: 1 },
  summary: { total: 4, done: 2, in_progress: 0, scheduled: 1, late: 0, missing: 1, percent: 50 },
  rows: [
    linha(serra, 'done', 'Visitado', { done_at: '2026-11-24 10:40:00', inspection_id: 41, days_since_last: 6 }),
    linha(sereno, 'done', 'Visitado', { done_at: '2026-11-19 15:10:00', inspection_id: 40, days_since_last: 11 }),
    linha(mangabeiras, 'scheduled', 'Marcado', { visit: { id: 2, date: hoje, start: '09:30', person_id: 7, person: 'Paula Teixeira' } }),
    linha(pampulha, 'missing', 'Falta marcar', { days_since_last: 20 }),
  ],
  can_schedule: true, can_schedule_team: false,
};
const painel = {
  condominium: { id: mangabeiras.id, name: mangabeiras.name, address: mangabeiras.address },
  tickets: [chamado(303, 'OCO202611290002', 'Barulho depois das 22h no 502', mangabeiras, { tag: 'Ocorrência', category: 'Ocorrência' })],
  urgent: 0,
  documents: [{ id: 2, title: 'Seguro do prédio', date: '2026-12-20', days: 20, label: 'Vence em 20 dias', condominium_id: mangabeiras.id, condominium: mangabeiras.name }],
  pending_from_last_visit: [chamado(299, 'SAC202611120007', 'Lâmpada queimada no hall da torre 2', mangabeiras, { tag: 'Manutenção', category: 'Manutenção', due_on: '2026-11-20', overdue: true, due_today: false })],
  last_visit: { id: 38, template: 'Visita de rotina', completed_at: '2026-11-12 10:00:00', issues: 2 },
};
const item = (id, position, section, label, result = 'pending', requires_photo = false) => ({ id, position, section, label, requires_photo, result, note: null, photos: [] });
const vistoria = {
  id: 42, condominium_id: mangabeiras.id, condominium: mangabeiras.name, template: 'Visita de rotina', status: 'in_progress',
  checkin: { at: `${hoje} 09:34:00`, status: 'inside', distance_m: 22, note: null }, summary: null, completed_at: null,
  counts: { pending: 4, ok: 3, issue: 1, not_applicable: 0 },
  items: [
    item(1, 1, 'Áreas comuns', 'Hall e corredores limpos', 'ok'), item(2, 2, 'Áreas comuns', 'Iluminação funcionando', 'issue', true),
    item(3, 3, 'Áreas comuns', 'Extintores no lugar e na validade', 'ok'), item(4, 4, 'Segurança', 'Portão da garagem', 'ok'),
    item(5, 5, 'Segurança', 'Câmeras gravando'), item(6, 6, 'Piscina e lazer', 'Água da piscina limpa', 'pending', true),
    item(7, 7, 'Piscina e lazer', 'Salão de festas em ordem'), item(8, 8, 'Reservatórios', 'Caixa d’água tampada'),
  ],
  editable: true,
};

export default {
  start: '/login',
  now: '2026-11-30T09:12:00-03:00',
  login: (page) => entrar(page),
  routes: [
    ['POST /team/app-sessions', () => sessao()],
    ['GET /team/me', me],
    [/^(POST|DELETE) \/team\/push-devices$/, { ok: true }],
    ['DELETE /team/app-sessions/current', { revoked: true }],
    ['GET /my-day', dia],
    ['GET /my-day/overdue', { count: 1, oldest: '2026-11-26', items: atrasadas }],
    ['GET /my-day/team', [{ id: 7, name: 'Paula Teixeira' }]],
    ['GET /my-day/recurrences', [{ id: 3, title: 'Conferir as leituras de água', type: 'task', start: '08:00', end: '09:00', frequency: 'every_30_days', label: 'De 30 em 30 dias', starts_on: '2026-10-31', ends_on: null, next_on: '2026-12-30', condominium_id: serra.id, condominium: serra.name }]],
    ['GET /my-day/visit-cycle', ciclo],
    [/^GET \/my-day\/visit\/\d+$/, painel],
    [/^GET \/inspections\/\d+$/, vistoria],
    ['POST /my-day/events', { id: 20, recurrence_id: null, created: 1 }],
    [/^POST \/my-day\/events\/\d+\/(status|move)$/, { id: 2, status: 'completed', starts_at: `${hoje} 15:00:00`, ends_at: null }],
  ],
};
