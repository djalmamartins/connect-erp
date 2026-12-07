import type { ApiClient, UploadFile } from './client';

/**
 * Rotas que o app Leituras usa (docs/api/openapi.yaml, tags Equipe e Leituras; ADR 0695).
 * Login da equipe: /team/app-sessions (ADR 0660). Leituras: /meter-readings/app/*.
 */
export type Session = { token: string; expires_at: string; idle_days: number };
export type LoginResult = { kind: 'ok'; session: Session } | { kind: 'twoFactor'; challenge: string };

export type Me = {
  id: number;
  name: string;
  first_name: string;
  email: string;
  role: { slug: string; name: string } | null;
  two_factor_enabled: boolean;
  can_view_meters?: boolean;
  can_record_meters?: boolean;
};

export type Kind = 'agua' | 'gas' | 'energia';
export type Progress = Partial<Record<Kind, { total: number; done: number }>>;

export type Building = {
  id: number;
  name: string;
  address: string;
  has_point: boolean;
  distance_m: number | null;
  here: boolean;
  kinds: Progress;
  /** Relógios ativos do prédio; 0 = falta cadastrar no ERP (Operacional > Relógios). */
  meters: number;
};

export type Issue = 'sequence_break' | 'zero' | 'spike' | 'drop';

export type MeterReading = {
  id: number;
  read_on: string;
  reading: number;
  consumption: number;
  billed: boolean;
  source: 'erp' | 'app';
  ocr_reading: number | null;
  notes: string | null;
  has_photo: boolean;
};

export type Meter = {
  meter_id: number;
  kind: Kind;
  unit: string;
  number: string;
  where: string | null;
  unit_id: number | null;
  unit_label: string;
  previous_reading: number;
  previous_read_on: string | null;
  average: number | null;
  reading: MeterReading | null;
  issues: Issue[];
};

export type Route = {
  condominium: { id: number; name: string; address: string; has_point: boolean };
  competence: string;
  closed: boolean;
  kinds: Progress;
  meters: Meter[];
};

export type NewReading = {
  meter_id: number;
  competence: string;
  reading: string;
  read_on: string;
  ocr_reading?: string | null;
  notes?: string | null;
  latitude?: number | null;
  longitude?: number | null;
};

/** Campos do envio (multipart): só o que tem valor. */
export function readingFields(input: NewReading): Record<string, string> {
  const out: Record<string, string> = {};
  for (const [key, value] of Object.entries(input)) {
    if (value === null || value === undefined || value === '') continue;
    out[key] = String(value);
  }
  return out;
}

export function leiturasApi(client: ApiClient) {
  return {
    async login(login: string, password: string, deviceName: string): Promise<LoginResult> {
      const data = await client.post<Session | { two_factor_required: true; challenge: string }>('/team/app-sessions', { login, password, device_name: deviceName });
      if ('two_factor_required' in data && data.two_factor_required) {
        return { kind: 'twoFactor', challenge: data.challenge };
      }
      return { kind: 'ok', session: data as Session };
    },
    verifyTwoFactor: (challenge: string, code: string) => client.post<Session>('/team/app-sessions/verify', { challenge, code }),
    logout: () => client.delete<{ revoked: boolean }>('/team/app-sessions/current'),
    registerPush: (token: string, platform: string) => client.post('/team/push-devices', { token, app: 'leituras', platform }),
    forgetPush: (token: string) => client.delete('/team/push-devices', { token, app: 'leituras' }),
    me: () => client.get<Me>('/team/me'),
    buildings: (position: { latitude: number; longitude: number } | null, competence?: string) =>
      client.get<Building[]>('/meter-readings/app/buildings', { latitude: position?.latitude, longitude: position?.longitude, competence }),
    route: (condominiumId: number, competence?: string) => client.get<Route>('/meter-readings/app/route', { condominium_id: condominiumId, competence }),
    record: (input: NewReading, photo: UploadFile | null) =>
      client.upload<{ id: number; consumption: number }>('/meter-readings/app/readings', readingFields(input), photo ? [{ field: 'photo', file: photo }] : []),
    markLocation: (condominiumId: number, position: { latitude: number; longitude: number }) =>
      client.post<{ saved: boolean }>(`/meter-readings/app/buildings/${condominiumId}/location`, position),
    photoUrl: (readingId: number) => client.url(`/meter-readings/${readingId}/photo`),
    authHeaders: () => client.authHeaders(),
  };
}

export type LeiturasApi = ReturnType<typeof leiturasApi>;
