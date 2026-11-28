import type { ApiClient } from './client';

/**
 * Rotas do app Portaria (docs/api/openapi.yaml, tag "App Portaria"; ADR 0696). O aparelho é ativado com o código de uso
 * único que a Connect gera no ERP (Portaria › App da portaria); cada porteiro entra no turno com o seu PIN.
 */
export type Device = {
  id: number;
  label: string;
  condominium: { id: number; name: string };
  gatehouse: { id: number; name: string } | null;
};
export type Staff = { id: number; name: string };
export type Shift = { device: Device; staff: Staff; started_at: string; expires_at: string };

export type Summary = {
  today: string;
  expected_visits: number;
  deliveries_waiting: number;
  inside_now: number;
  open_occurrences: number;
  reservations: { id: number; area: string; unit: string; starts: string | null; ends: string | null; confirmed: boolean }[];
  oldest_deliveries: Delivery[];
  logbook: LogEntry[];
};

export type UnitOption = { id: number; label: string };
export type Visitor = { id: number; name: string; document: string | null; permanent: boolean; valid_until: string | null; notes: string | null };
export type Unit = {
  id: number;
  label: string;
  residents: { first_name: string; relationship: string | null }[];
  expected: { id: number; name: string; document: string | null; expected_on: string; expected_until: string | null; authorized_by: string | null; notes: string | null }[];
  authorized: Visitor[];
  blocked: Visitor[];
};

export type EntryKind = 'visitante' | 'prestador' | 'entregador' | 'morador';
export type Visits = {
  inside: { id: number; name: string; kind: EntryKind; plate: string | null; entered_time: string; unit: string | null }[];
  expected: { id: number; name: string; unit_id: number; unit: string; expected_until: string | null; notes: string | null }[];
  today_total: number;
};

export type Carrier = 'correios' | 'mercado_livre' | 'amazon' | 'outra';
export type Delivery = {
  id: number;
  unit_id: number;
  unit: string;
  recipient: string;
  carrier: Carrier;
  tracking_code: string | null;
  received_on: string;
  received_time: string | null;
  waiting_days: number;
  picked_up_by: string | null;
  status: string;
};

export type LogEntry = { id: number; staff_name: string; body: string; created_at: string };
export type Occurrence = { id: number; subject: string; status: string; occurred_on: string; protocol: string | null; unit: string | null };
export type LostItem = { id: number; item: string; location: string | null; found_on: string; returned_on: string | null; returned_to: string | null; status: string };

export type NewEntry = {
  kind: EntryKind;
  person_name: string;
  unit_id?: number | null;
  person_document?: string | null;
  plate?: string | null;
  notes?: string | null;
  visit_forecast_id?: number | null;
};
export type NewDelivery = { unit_id: number; recipient: string; carrier: Carrier; tracking_code?: string | null; notes?: string | null };
export type NewOccurrence = { subject: string; description: string; priority: 'baixa' | 'media' | 'alta'; unit_id?: number | null };

export function portariaApi(client: ApiClient) {
  return {
    activate: (code: string) => client.post<{ device_token: string; device: Device }>('/gatehouse-app/activate', { code }),
    device: () => client.get<{ device: Device; staff: Staff[]; shift: Shift | null }>('/gatehouse-app/device'),
    startShift: (staffId: number, pin: string) =>
      client.post<{ shift_token: string; staff: Staff; expires_at: string }>('/gatehouse-app/shifts', { staff_id: staffId, pin }),
    endShift: () => client.delete<{ ended: boolean }>('/gatehouse-app/shifts/current'),
    me: () => client.get<Shift>('/gatehouse-app/me'),
    summary: () => client.get<Summary>('/gatehouse-app/summary'),
    units: (q: string) => client.get<UnitOption[]>('/gatehouse-app/units', { q }),
    unit: (id: number) => client.get<Unit>(`/gatehouse-app/units/${id}`),
    visits: () => client.get<Visits>('/gatehouse-app/visits'),
    enter: (input: NewEntry) => client.post<{ id: number; entered_time: string; kind: EntryKind }>('/gatehouse-app/entries', input),
    leave: (id: number) => client.post<{ id: number; left_time: string }>(`/gatehouse-app/entries/${id}/exit`),
    deliveries: (filter: 'waiting' | 'today') => client.get<Delivery[]>('/gatehouse-app/deliveries', { filter }),
    receive: (input: NewDelivery) => client.post<{ id: number; received_time: string }>('/gatehouse-app/deliveries', input),
    pickUp: (id: number, pickedUpBy: string) => client.post<{ id: number; status: string }>(`/gatehouse-app/deliveries/${id}/pickup`, { picked_up_by: pickedUpBy }),
    logbook: () => client.get<LogEntry[]>('/gatehouse-app/logbook'),
    note: (body: string) => client.post<LogEntry>('/gatehouse-app/logbook', { body }),
    occurrences: () => client.get<Occurrence[]>('/gatehouse-app/occurrences'),
    report: (input: NewOccurrence) => client.post<{ id: number; protocol: string; ticket_id: number }>('/gatehouse-app/occurrences', input),
    lostFound: () => client.get<LostItem[]>('/gatehouse-app/lost-found'),
    found: (input: { item: string; location?: string | null; notes?: string | null }) => client.post<{ id: number }>('/gatehouse-app/lost-found', input),
    giveBack: (id: number, returnedTo: string) => client.post<{ id: number; status: string }>(`/gatehouse-app/lost-found/${id}/return`, { returned_to: returnedTo }),
  };
}

export type PortariaApi = ReturnType<typeof portariaApi>;
