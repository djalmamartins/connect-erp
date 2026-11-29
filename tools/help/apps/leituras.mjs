/* Dados fictícios do app Connect Leituras para os prints da Central de Ajuda (ADR 0714). */
import { condominios, entrar, equipe, sessao } from './comum.mjs';

const [serra, pampulha, mangabeiras, sereno] = condominios;
const me = { ...equipe, can_view_meters: true, can_record_meters: true };
const progresso = (agua, gas) => ({ agua, ...(gas ? { gas } : {}) });
const predios = [
  { id: serra.id, name: serra.name, address: serra.address, has_point: true, distance_m: 12, here: true, kinds: progresso({ total: 8, done: 5 }, { total: 8, done: 8 }) },
  { id: mangabeiras.id, name: mangabeiras.name, address: mangabeiras.address, has_point: true, distance_m: 2300, here: false, kinds: progresso({ total: 24, done: 0 }) },
  { id: sereno.id, name: sereno.name, address: sereno.address, has_point: false, distance_m: null, here: false, kinds: progresso({ total: 32, done: 32 }) },
  { id: pampulha.id, name: pampulha.name, address: pampulha.address, has_point: true, distance_m: 9800, here: false, kinds: progresso({ total: 16, done: 4 }) },
];
const lida = (id, reading, consumption, source = 'app') => ({ id, read_on: '2026-11-29', reading, consumption, billed: false, source, ocr_reading: source === 'app' ? reading : null, notes: null, has_photo: source === 'app' });
const aptos = ['101', '102', '103', '104', '201', '202', '203', '204'];
const medidores = aptos.map((apto, i) => {
  const bloco = 'Bloco A · Apto ' + apto;
  const anterior = 1180 + i * 37.5;
  const feito = i < 5;
  const pico = i === 2;
  const consumo = pico ? 41 : 14 + i;
  return {
    meter_id: 500 + i, kind: 'agua', unit: 'm³', number: `HD-${2400 + i}`, where: i < 4 ? 'Corredor do 1º andar' : 'Corredor do 2º andar',
    unit_id: 1100 + Number(apto), unit_label: bloco, previous_reading: anterior, previous_read_on: '2026-10-29', average: 15 + i,
    reading: feito ? lida(900 + i, anterior + consumo, consumo, i === 0 ? 'erp' : 'app') : null, issues: pico ? ['spike'] : [],
  };
});
const gas = aptos.map((apto, i) => ({
  meter_id: 600 + i, kind: 'gas', unit: 'm³', number: `GS-${700 + i}`, where: 'Central de gás', unit_id: 1100 + Number(apto), unit_label: 'Bloco A · Apto ' + apto,
  previous_reading: 310 + i * 4, previous_read_on: '2026-10-29', average: 6, reading: lida(950 + i, 316 + i * 4, 6, 'erp'), issues: [],
}));

export default {
  start: '/login',
  login: (page) => entrar(page),
  routes: [
    ['POST /team/app-sessions', () => sessao()],
    ['GET /team/me', me],
    [/^(POST|DELETE) \/team\/push-devices$/, { ok: true }],
    ['DELETE /team/app-sessions/current', { revoked: true }],
    ['GET /meter-readings/app/buildings', predios],
    ['GET /meter-readings/app/route', { condominium: { id: serra.id, name: serra.name, address: serra.address, has_point: true }, competence: '2026-11', closed: false, kinds: { agua: { total: 8, done: 5 }, gas: { total: 8, done: 8 } }, meters: [...medidores, ...gas] }],
    ['POST /meter-readings/app/readings', { id: 990, consumption: 16 }],
    [/^POST \/meter-readings\/app\/buildings\/\d+\/location$/, { saved: true }],
  ],
};
