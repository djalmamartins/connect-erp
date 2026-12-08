/* Dados fictícios do app Connect Ponto para os prints da Central de Ajuda (ADR 0714). */
import { condominios, dia } from './comum.mjs';

const [serra] = condominios;
const worker = { type: 'employee', name: 'Geraldo Martins', job: 'Porteiro', document_masked: '***.456.789-**', employer: serra.name };
const lugar = { key: 'c11', name: serra.name, latitude: serra.latitude, longitude: serra.longitude, radius_m: 30 };
const hoje = dia(0);
const marca = (id, at, method = 'gps', nsr = id) => ({ id, punched_at: at, method, offline: false, nsr });
const recibo = (id, at, method = 'gps') => ({
  id, nsr: 1000 + id, punched_at: at, method, offline: false, place: serra.name, distance_m: 18,
  employer: { name: serra.name, document: '00.000.000/0001-00', address: 'Rua Grão Mogol, 410 · Sion · Belo Horizonte/MG' },
  worker: { name: worker.name, document_masked: worker.document_masked },
  hash: '9f2c5e7a1b8d4c3e6f0a9b2d7c4e1f8a3b6d9c2e5f8a1b4d7c0e3f6a9b2c5d8e',
  code: '9F2C-5E7A-1B8D',
});
const dias = [];
for (let d = 1; d <= 28; d++) {
  const date = `2026-11-${String(d).padStart(2, '0')}`;
  const wd = new Date(`${date}T12:00:00Z`).getUTCDay();
  if (wd === 0) continue;
  const incomplete = d === 18;
  dias.push({ date, minutes: incomplete ? 0 : 528, hours: incomplete ? '0h00' : '8h48', incomplete, punches: incomplete ? [marca(d * 10, `${date}T06:01:00-03:00`)] : [marca(d * 10, `${date}T06:01:00-03:00`), marca(d * 10 + 1, `${date}T10:00:00-03:00`), marca(d * 10 + 2, `${date}T11:00:00-03:00`), marca(d * 10 + 3, `${date}T15:49:00-03:00`)] });
}
dias.reverse();

export default {
  start: '/',
  async login(page, state) {
    if (state.options?.etapa === 'ativar') return;
    const inputs = page.locator('input');
    await inputs.first().waitFor({ timeout: 15000 });
    await inputs.nth(0).fill('12345678909');
    await inputs.nth(1).fill('482913');
    await page.getByRole('button', { name: 'Ativar este celular' }).click();
    await page.waitForTimeout(1800);
  },
  routes: [
    ['POST /time-clock/app/activate', { token: 'tck_ficticio', worker }],
    ['GET /time-clock/app/me', { worker, places: [lugar], today: [marca(901, `${hoje}T06:01:00-03:00`)], next: 'out', server_time: `${hoje}T09:12:00-03:00`, rules: { max_accuracy_m: 100, qr_max_m: 300 } }],
    ['GET /time-clock/app/month', { month: '2026-11', days: dias, minutes: 528 * (dias.length - 1), hours: `${Math.floor((528 * (dias.length - 1)) / 60)}h${String((528 * (dias.length - 1)) % 60).padStart(2, '0')}`, incomplete_days: 1, pending_adjustments: 0 }],
    ['GET /time-clock/app/receipts', [recibo(901, `${hoje}T06:01:00-03:00`), recibo(900, '2026-11-28T15:49:00-03:00'), recibo(899, '2026-11-28T11:00:00-03:00', 'qr'), recibo(898, '2026-11-28T10:00:00-03:00'), recibo(897, '2026-11-28T06:01:00-03:00')]],
    ['POST /time-clock/app/adjustments', { id: 3, status: 'pending' }],
  ],
};
