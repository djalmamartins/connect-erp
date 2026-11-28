import type { ApiClient } from './client';

/** Contrato do app Connect Ponto com /api/v1/time-clock/app (ADR 0697). */

export type Worker = { type: 'employee' | 'team'; name: string; job: string; document_masked: string; employer: string };

export type Place = { key: string; name: string; latitude: number; longitude: number; radius_m: number };

export type PunchBrief = { id: number; punched_at: string; method: 'gps' | 'qr' | 'adjustment'; offline: boolean; nsr: number };

export type Me = {
  worker: Worker;
  places: Place[];
  today: PunchBrief[];
  next: 'in' | 'out';
  server_time: string;
  rules: { max_accuracy_m: number; qr_max_m: number };
};

export type Receipt = {
  id: number;
  nsr: number;
  punched_at: string;
  method: 'gps' | 'qr' | 'adjustment';
  offline: boolean;
  place: string | null;
  distance_m: number | null;
  employer: { name: string; document: string | null; address: string | null };
  worker: { name: string; document_masked: string };
  hash: string;
  code: string;
  repeated?: boolean;
};

export type MonthDay = { date: string; minutes: number; hours: string; incomplete: boolean; punches: PunchBrief[] };

export type Month = { month: string; days: MonthDay[]; minutes: number; hours: string; incomplete_days: number; pending_adjustments: number };

export type PunchInput = {
  latitude: number | null;
  longitude: number | null;
  accuracy: number | null;
  mocked: boolean;
  qr?: string;
  offline?: boolean;
  device_time?: string;
  client_id: string;
};

export type AdjustmentInput = { kind: 'include'; requested_at: string; reason: string } | { kind: 'disregard'; punch_id: number; reason: string };

export function pontoApi(client: ApiClient) {
  return {
    activate: (cpf: string, code: string, deviceName: string) =>
      client.post<{ token: string; worker: Worker }>('/time-clock/app/activate', { cpf, code, device_name: deviceName }),
    me: () => client.get<Me>('/time-clock/app/me'),
    punch: (input: PunchInput) => client.post<Receipt>('/time-clock/app/punches', input),
    month: (month: string) => client.get<Month>('/time-clock/app/month', { month }),
    receipts: () => client.get<Receipt[]>('/time-clock/app/receipts'),
    adjust: (input: AdjustmentInput) => client.post<{ id: number; status: string }>('/time-clock/app/adjustments', input),
    logout: () => client.delete<{ signed_out: boolean }>('/time-clock/app/session'),
  };
}

export type PontoApi = ReturnType<typeof pontoApi>;
