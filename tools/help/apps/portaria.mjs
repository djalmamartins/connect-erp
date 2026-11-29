/* Dados fictícios do app Connect Portaria para os prints da Central de Ajuda (ADR 0713). */
import { condominios, dia, quando } from './comum.mjs';

const [serra] = condominios;
const device = { id: 3, label: 'Tablet do balcão', condominium: { id: serra.id, name: serra.name }, gatehouse: { id: 1, name: 'Portaria principal' } };
const staff = [{ id: 21, name: 'Geraldo' }, { id: 22, name: 'Rosângela' }, { id: 23, name: 'Wellington' }];
const shift = { device, staff: staff[0], started_at: quando(190), expires_at: quando(-650) };
const entregas = [
  { id: 41, unit_id: 1104, unit: 'Bloco A · Apto 104', recipient: 'Lúcia Andrade', carrier: 'mercado_livre', tracking_code: 'MLB-FICTICIO-1', received_on: dia(0), received_time: '08:40', waiting_days: 0, picked_up_by: null, status: 'active' },
  { id: 38, unit_id: 1302, unit: 'Bloco A · Apto 302', recipient: 'Renato Silva', carrier: 'correios', tracking_code: 'QB111111111BR', received_on: '2026-11-23', received_time: '15:10', waiting_days: 6, picked_up_by: null, status: 'active' },
  { id: 40, unit_id: 2201, unit: 'Bloco B · Apto 201', recipient: 'Família Costa', carrier: 'amazon', tracking_code: null, received_on: '2026-11-28', received_time: '11:25', waiting_days: 1, picked_up_by: null, status: 'active' },
];
const livro = [
  { id: 9, staff_name: 'Rosângela', body: 'Portão da garagem fechando devagar. Avisei a administração.', created_at: quando(620) },
  { id: 10, staff_name: 'Geraldo', body: 'Entrega de móveis no Apto 502 às 14h, pelo elevador de serviço.', created_at: quando(60) },
];
const unidade = {
  id: 1104,
  label: 'Bloco A · Apto 104',
  residents: [{ first_name: 'Lúcia', relationship: 'Proprietária' }, { first_name: 'Pedro', relationship: 'Morador' }, { first_name: 'Júlia', relationship: 'Moradora' }],
  expected: [{ id: 55, name: 'Marcos Pereira (eletricista)', document: '***.456.789-**', expected_on: dia(0), expected_until: dia(0), authorized_by: 'Lúcia', notes: 'Troca do chuveiro' }],
  authorized: [{ id: 61, name: 'Dona Zélia (diarista)', document: null, permanent: true, valid_until: null, notes: 'Terças e sextas' }],
  blocked: [{ id: 62, name: 'Ex-inquilino Paulo R.', document: null, permanent: true, valid_until: null, notes: 'Pedido da proprietária' }],
};

export default {
  start: '/',
  async login(page, state) {
    const etapa = state.options?.etapa || '';
    if (etapa === 'ativar') return;
    await page.locator('input').first().fill('KQ7M-3RTA');
    await page.getByText('Ativar este aparelho', { exact: true }).click();
    await page.waitForTimeout(1500);
    if (etapa === 'quem') return;
    await page.getByText('Geraldo', { exact: true }).first().click();
    await page.waitForTimeout(400);
    if (etapa === 'pin') return;
    for (const n of ['1', '9', '7', '3']) await page.getByText(n, { exact: true }).last().click();
    await page.waitForTimeout(1800);
  },
  routes: [
    ['POST /gatehouse-app/activate', { device_token: 'gdv_ficticio', device }],
    ['GET /gatehouse-app/device', { device, staff, shift: null }],
    ['POST /gatehouse-app/shifts', { shift_token: 'gsh_ficticio', staff: staff[0], expires_at: shift.expires_at }],
    ['DELETE /gatehouse-app/shifts/current', { ended: true }],
    ['GET /gatehouse-app/me', shift],
    ['GET /gatehouse-app/summary', { today: dia(0), expected_visits: 3, deliveries_waiting: 3, inside_now: 2, open_occurrences: 1, reservations: [{ id: 71, area: 'Churrasqueira da cobertura', unit: 'Bloco B · Apto 201', starts: '12:00', ends: '17:00', confirmed: true }], oldest_deliveries: [entregas[1]], logbook: livro }],
    ['GET /gatehouse-app/units', [{ id: 1101, label: 'Bloco A · Apto 101' }, { id: 1104, label: 'Bloco A · Apto 104' }, { id: 1201, label: 'Bloco A · Apto 201' }]],
    [/^GET \/gatehouse-app\/units\/\d+$/, unidade],
    ['GET /gatehouse-app/visits', { inside: [
      { id: 801, name: 'Marcos Pereira', kind: 'prestador', plate: null, entered_time: '08:55', unit: 'Bloco A · Apto 104' },
      { id: 802, name: 'Entregador iFood', kind: 'entregador', plate: 'PXA-2C34', entered_time: '09:05', unit: 'Bloco B · Apto 402' },
    ], expected: [
      { id: 56, name: 'Ana Clara (sobrinha)', unit_id: 2301, unit: 'Bloco B · Apto 301', expected_until: null, notes: null },
      { id: 57, name: 'Técnico da internet', unit_id: 1201, unit: 'Bloco A · Apto 201', expected_until: null, notes: 'Entre 13h e 17h' },
    ], today_total: 6 }],
    ['POST /gatehouse-app/entries', { id: 803, entered_time: '09:12', kind: 'visitante' }],
    ['GET /gatehouse-app/deliveries', entregas],
    ['GET /gatehouse-app/logbook', livro],
    ['GET /gatehouse-app/occurrences', [{ id: 88, subject: 'Barulho depois das 22h', status: 'open', occurred_on: '2026-11-28', protocol: 'OCO202611290002', unit: 'Torre 1 · Apto 402' }]],
    ['GET /gatehouse-app/lost-found', [
      { id: 5, item: 'Guarda-chuva preto', location: 'Hall do Bloco A', found_on: '2026-11-27', returned_on: null, returned_to: null, status: 'active' },
      { id: 4, item: 'Chave com chaveiro do Cruzeiro', location: 'Garagem', found_on: '2026-11-20', returned_on: '2026-11-21', returned_to: 'Renato (Apto 302)', status: 'returned' },
    ]],
  ],
};
