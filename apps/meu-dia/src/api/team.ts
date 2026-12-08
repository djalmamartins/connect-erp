/**
 * Rotas que o app Meu Dia usa na API REST do Connect ERP (/api/v1).
 *
 * - Sessão do aparelho da equipe (ADR 0660): POST /team/app-sessions (+ /verify para o 2FA), DELETE /team/app-sessions/current,
 *   GET /team/me e POST/DELETE /team/push-devices com app "meu-dia".
 * - Meu Dia (ADR 0630 e 0658): GET /my-day, GET /my-day/overdue, GET /my-day/team, GET /my-day/visit/{condominium_id}, POST /my-day/events e
 *   POST /my-day/events/{id}/status e POST /my-day/events/{id}/move (adiar, ADR 0668). As regras são as mesmas da tela /meu-dia do ERP: cada pessoa vê o próprio dia e
 *   só quem tem "ver a equipe" (erp.myday.team) vê o dia de outra pessoa ou marca tarefa para ela.
 * - Vistoria (ADR 0663): POST /inspections (check-in), GET /inspections/{id}, PUT /inspections/{id}/items/{item},
 *   POST /inspections/{id}/items/{item}/photos e POST /inspections/{id}/complete, com as regras da tela de vistoria.
 * - Tarefas que se repetem e visitas da quinzena (ADR 0689): repeat/repeat_until em POST /my-day/events, GET /my-day/recurrences,
 *   POST /my-day/recurrences/{id}/stop, GET /my-day/visit-cycle e POST /my-day/visit-cycle/schedule.
 * Datas AAAA-MM-DD, horas HH:MM.
 */
import type { ApiClient, UploadFile } from './client';

export type Session = { token: string; expires_at: string; idle_days: number };
export type LoginResult = { kind: 'ok'; session: Session } | { kind: 'twoFactor'; challenge: string };

export type Me = {
  id: number;
  name: string;
  email: string;
  /** Foto do perfil (miniatura) ou null: o app mostra as iniciais (ADR 0699). */
  photo?: string | null;
  role?: { slug: string; name: string } | null;
  can_see_team: boolean;
  can_attend_sac?: boolean;
  /** erp.inspections.perform: faz a vistoria pelo app (ADR 0663). */
  can_inspect?: boolean;
};

export type Person = { id: number; name: string };

export type EventType = 'meeting' | 'task' | 'deadline' | 'support' | 'visit';
export type EventStatus = 'scheduled' | 'completed' | 'cancelled';

export type DayEvent = {
  id: number;
  title: string;
  description: string;
  starts_at: string;
  ends_at: string | null;
  start: string;
  end: string | null;
  minutes: number;
  type: EventType;
  type_label: string;
  status: EventStatus;
  condominium_id: number | null;
  condominium: string | null;
  ticket_id: number | null;
  protocol: string | null;
  /** Dia passou e ainda está marcado (ADR 0658). */
  overdue?: boolean;
  /** Tarefa que se repete (ADR 0689): a regra e o rótulo ("Todo dia 28 do mês"). */
  recurrence_id?: number | null;
  repeat_label?: string | null;
  /** Fim de semana e feriado (ADR 0771): dia original, "Era sáb 12/12", e para onde vai o "Passar para segunda". */
  shifted_from?: string | null;
  shift_label?: string | null;
  can_push_forward?: boolean;
  push_to?: string | null;
};

/** O que se escolhe numa tarefa nova (ADR 0701). */
export type RepeatFrequency = 'daily' | 'every_15_days' | 'every_30_days';
/** Inclui as regras antigas (ADR 0689), que seguem valendo até alguém parar. */
export type RecurrenceFrequency = RepeatFrequency | 'weekdays' | 'weekly' | 'biweekly' | 'monthly';

/** Regra de uma tarefa que se repete (GET /my-day/recurrences, ADR 0689). */
export type Recurrence = {
  id: number;
  title: string;
  type: EventType;
  start: string;
  end: string | null;
  frequency: RecurrenceFrequency;
  label: string;
  starts_on: string;
  ends_on: string | null;
  next_on: string | null;
  condominium_id: number | null;
  condominium: string | null;
};

export type VisitStatus = 'done' | 'in_progress' | 'scheduled' | 'late' | 'missing' | 'missed';

/** Visitas da quinzena (GET /my-day/visit-cycle, ADR 0689): todos os prédios do acesso. */
export type VisitCycle = {
  period: { key: string; half: 1 | 2; start: string; end: string; label: string; previous: string; next: string; closed: boolean; current: boolean; business_days_left: number };
  summary: { total: number; done: number; in_progress: number; scheduled: number; late: number; missing: number; percent: number };
  rows: {
    condominium_id: number;
    condominium: string;
    address: string;
    status: VisitStatus;
    status_label: string;
    done_at: string | null;
    inspection_id: number | null;
    open_inspection_id: number | null;
    visit: { id: number; date: string; start: string; person_id: number | null; person: string | null } | null;
    last_visit_at: string | null;
    days_since_last: number | null;
  }[];
  can_schedule: boolean;
  can_schedule_team: boolean;
};

export type ScheduleVisits = { period?: string; assigned_to?: number; start?: string; per_day?: number; minutes?: number };

export type Ticket = {
  id: number;
  protocol: string;
  subject: string;
  priority: string;
  priority_label: string;
  tag: string;
  status: string;
  status_label: string;
  category: string;
  due_at: string;
  due_on: string;
  overdue: boolean;
  due_today: boolean;
  condominium_id?: number | null;
  condominium?: string | null;
};

export type Visit = {
  plan_id: number;
  condominium_id: number;
  condominium: string;
  address: string;
  template: string;
  frequency_label: string;
  due_on: string;
  overdue: boolean;
  template_id?: number;
  open_inspection_id?: number | null;
};

export type Deadline = { id: number; title: string; date: string; days: number; label: string; condominium_id?: number; condominium?: string };

export type StripDay = { date: string; weekday: string; day: number; count: number; today: boolean; selected: boolean; overdue?: number };

export type OverdueKind = 'event' | 'ticket' | 'visit' | 'deadline' | 'bill' | 'maintenance' | 'routine';

/** Conta a pagar no Meu Dia de quem cuida do financeiro do condomínio (ADR 0706). */
export type Bill = {
  /** Negativo nas contas da própria Connect (source company, ADR 0707) e nas contas fixas previstas (source forecast, ADR 0746). */
  id: number;
  /** Vencimento gravado, quando cai no fim de semana ou feriado e a conta aparece no dia útil (ADR 0771). */
  shifted_from?: string | null;
  source?: 'condominium' | 'company' | 'forecast';
  link?: string;
  amount_pending?: boolean;
  condominium_id: number;
  condominium: string;
  description: string;
  supplier: string | null;
  amount_cents: number;
  due_on: string;
  paid_on: string | null;
  payment_method: string | null;
  payment_label: string | null;
  automatic: boolean;
  bank_account_id: number | null;
  debit_failed: boolean;
  debit_failed_note: string | null;
  recurring: boolean;
  amount_varies: boolean;
  above_average_pct: number | null;
  overdue: boolean;
  days_late: number;
  status: 'open' | 'due_today' | 'overdue' | 'debit_failed' | 'paid';
};

/** Manutenção agendada de um condomínio, para toda a equipe (ADR 0750). */
export type Maintenance = {
  id: number;
  condominium_id: number;
  condominium: string;
  service: string;
  supplier: string | null;
  planned_on: string;
  /** Data marcada no fim de semana ou feriado; planned_on é o dia útil anterior (ADR 0771). */
  shift_label?: string | null;
  frequency: string;
  frequency_label: string;
  status: 'active' | 'running' | 'done';
  status_label: string;
  done: boolean;
  overdue: boolean;
  days_late: number;
  link: string;
};

/** Rotina automática do Meu Dia por papel (ADR 0758): o sistema monta sozinho e tira quando o trabalho é feito. */
export type Routine = {
  key: string;
  routine: string;
  area: 'financial' | 'operational' | 'attendance' | 'administrative' | 'system';
  area_label: string;
  title: string;
  detail: string;
  condominium_id: number | null;
  condominium: string | null;
  period: string;
  starts_on: string;
  due_on: string;
  count: number;
  manual: boolean;
  done: boolean;
  overdue: boolean;
  days_late: number;
  /** own = da pessoa (tem o Feito); follow = acompanhar; late = acompanhar só porque ficou para trás. */
  mode: 'own' | 'follow' | 'late';
  can_check: boolean;
  link: string;
};

/** O que ficou para trás de uma pessoa da equipe, para o Gerente e o Administrador global (ADR 0758). */
export type TeamLate = { person_id: number; name: string; count: number; oldest: string; items: OverdueItem[] };

export type WeekBills = { count: number; open: number; total_cents: number; open_cents: number; automatic: number; failed: number };

/** Tarefa que ficou para trás e foi levada para hoje até fechar (ADR 0658). */
export type OverdueItem = {
  kind: OverdueKind;
  id: number;
  title: string;
  due_on: string;
  days_late: number;
  condominium_id?: number | null;
  condominium?: string | null;
  ticket_id?: number | null;
  protocol?: string | null;
  status?: string;
  /** Só nas rotinas (kind routine, ADR 0758): o id é 0, a chave é key. */
  key?: string;
  routine?: string;
  period?: string;
  area_label?: string;
  detail?: string;
  can_check?: boolean;
  /** Só nas contas (kind bill, ADR 0706). */
  amount_cents?: number;
  payment_label?: string | null;
  automatic?: boolean;
  bank_account_id?: number | null;
  /** Quem está com o item (ADR 0772): a pessoa do Meu Dia; na manutenção, quem agendou ("Agendou") ou a Equipe. */
  responsible?: { id: number | null; name: string; role: string; initials: string; photo: string | null } | null;
};

export type Day = {
  date: string;
  today: string;
  person: Person;
  summary: {
    commitments: number;
    commitment_minutes: number;
    done: number;
    to_schedule: number;
    waiting: number;
    overdue: number;
    overdue_oldest?: string | null;
    unassigned?: number;
    week_visits: number;
    week_condominiums: number;
    week_bills?: WeekBills;
    week_maintenances?: { count: number; open: number; overdue: number };
    routines?: { count: number; open: number; overdue: number; follow: number };
    week_routines?: { count: number; open: number; overdue: number; follow: number };
  };
  week: StripDay[];
  strip: StripDay[];
  events: DayEvent[];
  week_events: DayEvent[];
  day_visits: Visit[];
  day_deadlines: Ticket[];
  to_schedule: Ticket[];
  waiting: Ticket[];
  visits: Visit[];
  deadlines: Deadline[];
  overdue?: OverdueItem[];
  unassigned?: Ticket[];
  recurrences?: Recurrence[];
  /** Contas a pagar da semana e do dia (ADR 0706). */
  bills?: Bill[];
  day_bills?: Bill[];
  /** Manutenções agendadas da semana e do dia (ADR 0750). */
  maintenances?: Maintenance[];
  day_maintenances?: Maintenance[];
  /** Rotinas automáticas por papel da semana e do dia (ADR 0758). */
  routines?: Routine[];
  day_routines?: Routine[];
  /** Só Gerente e Administrador global, no dia de hoje (ADR 0758). */
  team_late?: TeamLate[];
};

/** Painel da visita (GET /my-day/visit/{condominium_id}): o que acompanhar no prédio antes de entrar. */
export type VisitPanel = {
  condominium: { id: number; name: string; address: string };
  tickets: Ticket[];
  urgent: number;
  documents: Deadline[];
  pending_from_last_visit: Ticket[];
  last_visit: { id: number; template: string; completed_at: string; issues: number } | null;
};

export type InspectionResult = 'pending' | 'ok' | 'issue' | 'not_applicable';

export type InspectionItem = {
  id: number;
  position: number;
  section: string;
  label: string;
  requires_photo: boolean;
  result: InspectionResult;
  note: string | null;
  photos: InspectionPhoto[];
  /** Quadro da vistoria (ADR 0723). Servidores antigos não mandam: o app usa result. */
  situation?: InspectionSituation;
  responsible?: { id: number; name: string } | null;
  team?: { id: number; name: string; in_my_day: boolean }[];
  due_date?: string | null;
  work_date?: string | null;
  in_my_day?: boolean;
  editable?: boolean;
  comments_count?: number;
};

/** Situação do item no quadro, igual ao checklist de chegada (ADR 0723). */
export type InspectionSituation = InspectionResult | 'in_progress' | 'resolved';

export type InspectionBoardInput = {
  situation?: InspectionSituation;
  note?: string;
  responsible_user_id?: number | null;
  team_user_ids?: number[];
  due_date?: string | null;
  work_date?: string | null;
};

/** Vistoria presencial (CN-001, rotas /inspections): check-in, itens, fotos e conclusão. */
export type Inspection = {
  id: number;
  condominium_id: number;
  condominium: string;
  template: string;
  status: 'in_progress' | 'completed' | 'cancelled';
  checkin: { at: string; status: string; distance_m: number | null; note: string | null };
  summary: string | null;
  completed_at: string | null;
  counts: Record<InspectionResult, number>;
  items: InspectionItem[];
  editable: boolean;
};

export type CheckIn = { condominium_id: number; template_id: number; latitude?: number; longitude?: number; accuracy?: number; checkin_note?: string };

export type Overdue = { count: number; oldest: string | null; items: OverdueItem[] };

export type NewTask = {
  title: string;
  date: string;
  start: string;
  end?: string;
  type: EventType;
  description?: string;
  assigned_to?: number;
  ticket_id?: number;
  repeat?: RepeatFrequency;
  repeat_until?: string;
};

/** Foto do item; api_path é o GET /inspections/{id}/photos/{photo} (ADR 0674), que aceita o token do app. */
export type InspectionPhoto = { id: number; url: string; api_path?: string; created_at: string };

/** Cabeçalho do envio guardado no celular (ADR 0791). */
function idem(key?: string): Record<string, string> {
  return key ? { 'Idempotency-Key': key } : {};
}

export function teamApi(client: ApiClient) {
  return {
    async login(login: string, password: string, deviceName: string): Promise<LoginResult> {
      const data = await client.post<Session & { two_factor_required?: boolean; challenge?: string }>('/team/app-sessions', {
        login,
        password,
        device_name: deviceName,
        app: 'meu-dia',
      });
      if (data?.two_factor_required && data.challenge) {
        return { kind: 'twoFactor', challenge: data.challenge };
      }
      return { kind: 'ok', session: data };
    },
    verifyTwoFactor: (challenge: string, code: string) => client.post<Session>('/team/app-sessions/verify', { challenge, code }),
    logout: () => client.delete<{ revoked: boolean }>('/team/app-sessions/current'),
    me: () => client.get<Me>('/team/me'),
    team: () => client.get<Person[]>('/my-day/team'),
    day: (date?: string, personId?: number | null) => client.get<Day>('/my-day', { date, person_id: personId ?? undefined }),
    overdue: (personId?: number | null) => client.get<Overdue>('/my-day/overdue', { person_id: personId ?? undefined }),
    visit: (condominiumId: number) => client.get<VisitPanel>(`/my-day/visit/${condominiumId}`),
    startInspection: (checkin: CheckIn) => client.post<Inspection>('/inspections', checkin),
    inspection: (id: number) => client.get<Inspection>(`/inspections/${id}`),
    answer: (id: number, itemId: number, result: InspectionResult, note: string) =>
      client.put<Inspection>(`/inspections/${id}/items/${itemId}`, { result, note }),
    board: (id: number, itemId: number, input: InspectionBoardInput) =>
      client.put<Inspection>(`/inspections/${id}/items/${itemId}/board`, input),
    /** key = Idempotency-Key (ADR 0791): repetir a mesma chave não grava a foto duas vezes. */
    addPhoto: (id: number, itemId: number, file: UploadFile, position?: { latitude: number; longitude: number }, key?: string) =>
      client.upload<{ id: number }>(
        `/inspections/${id}/items/${itemId}/photos`,
        position ? { latitude: String(position.latitude), longitude: String(position.longitude) } : {},
        [{ field: 'photo', file }],
        idem(key),
      ),
    deletePhoto: (id: number, photoId: number) => client.delete<Inspection>(`/inspections/${id}/photos/${photoId}`),
    /** Origem da imagem com o cabeçalho do token, para o <Image> do React Native. */
    photoSource: (path: string) => ({ uri: client.url(path), headers: client.authHeaders() }),
    cancelInspection: (id: number, reason: string) => client.post<Inspection>(`/inspections/${id}/cancel`, { reason }),
    completeInspection: (id: number, summary: string, key?: string) => client.post<Inspection>(`/inspections/${id}/complete`, { summary }, {}, idem(key)),
    createTask: (task: NewTask, key?: string) => client.post<{ id: number; recurrence_id?: number | null; created?: number }>('/my-day/events', task, {}, idem(key)),
    recurrences: (personId?: number | null) => client.get<Recurrence[]>('/my-day/recurrences', { person_id: personId ?? undefined }),
    payBill: (id: number, body: { paid_on?: string; bank_account_id?: number } = {}) => client.post<Bill>(`/my-day/bills/${id}/pay`, body),
    checkDebit: (id: number, ok: boolean, note?: string) => client.post<Bill>(`/my-day/bills/${id}/debit`, { ok, note }),
    checkRoutine: (body: { routine: string; condominium_id: number; period: string; done?: boolean }) =>
      client.post<{ routine: string; condominium_id: number; period: string; done: boolean; title: string }>('/my-day/routines/check', body),
    stopRecurrence: (id: number) => client.post<{ id: number; removed: number }>(`/my-day/recurrences/${id}/stop`, {}),
    visitCycle: (period?: string) => client.get<VisitCycle>('/my-day/visit-cycle', { period }),
    scheduleVisits: (body: ScheduleVisits) => client.post<{ created: number; days: string[]; assigned_to: number }>('/my-day/visit-cycle/schedule', body),
    moveEvent: (id: number, date: string, start: string, end?: string) =>
      client.post<{ id: number; starts_at: string; ends_at: string | null }>(`/my-day/events/${id}/move`, end ? { date, start, end } : { date, start }),
    setStatus: (id: number, status: EventStatus) => client.post<{ id: number; status: EventStatus }>(`/my-day/events/${id}/status`, { status }),
    registerPush: (token: string, platform: string) => client.post<unknown>('/team/push-devices', { token, platform, app: 'meu-dia' }),
    forgetPush: (token: string) => client.delete<unknown>('/team/push-devices', { token, app: 'meu-dia' }),
  };
}

export type TeamApi = ReturnType<typeof teamApi>;
