import { ApiError, createClient } from '../src/api/client';
import { portariaApi } from '../src/api/portaria';

function fakeFetch(status: number, body: unknown) {
  const calls: { url: string; init: RequestInit }[] = [];
  const impl = (async (url: string, init: RequestInit) => {
    calls.push({ url, init });
    return { ok: status < 400, status, text: async () => JSON.stringify(body) } as Response;
  }) as unknown as typeof fetch;
  return { calls, impl };
}

describe('API do app Portaria', () => {
  it('manda o token do turno e monta a busca de unidades', async () => {
    const f = fakeFetch(200, { data: [{ id: 1, label: 'Bloco A · 101' }] });
    const api = portariaApi(createClient({ baseUrl: 'https://erp.exemplo/', getToken: () => 'gsh_abc', fetchImpl: f.impl }));
    const units = await api.units('101');
    expect(units[0].label).toBe('Bloco A · 101');
    expect(f.calls[0].url).toBe('https://erp.exemplo/api/v1/gatehouse-app/units?q=101');
    expect((f.calls[0].init.headers as Record<string, string>).Authorization).toBe('Bearer gsh_abc');
  });

  it('turno vencido vira ApiError 401 com o código shift_ended', async () => {
    const f = fakeFetch(401, { error: { code: 'shift_ended', message: 'O turno terminou. Entre de novo com o seu PIN.' } });
    const api = portariaApi(createClient({ baseUrl: 'https://erp.exemplo', getToken: () => 'gsh_x', fetchImpl: f.impl }));
    await expect(api.summary()).rejects.toMatchObject({ status: 401, code: 'shift_ended' });
    await expect(api.summary()).rejects.toBeInstanceOf(ApiError);
  });

  it('entrada vai como JSON para /entries', async () => {
    const f = fakeFetch(201, { data: { id: 9, entered_time: '10:30', kind: 'visitante' } });
    const api = portariaApi(createClient({ baseUrl: 'https://erp.exemplo', getToken: () => 'gsh_x', fetchImpl: f.impl }));
    const r = await api.enter({ kind: 'visitante', person_name: 'Ana', unit_id: 3 });
    expect(r.entered_time).toBe('10:30');
    expect(f.calls[0].init.method).toBe('POST');
    expect(JSON.parse(String(f.calls[0].init.body))).toEqual({ kind: 'visitante', person_name: 'Ana', unit_id: 3 });
  });
});
