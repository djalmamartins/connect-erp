/*
 * Dados fictícios comuns aos prints dos apps (ADR 0714). Tudo inventado, em Minas Gerais: prédios, pessoas,
 * e-mails (@exemplo.com.br) e telefones (31) 9 0000-xxxx. Nada vem de banco, lab ou produção.
 */
export const condominios = [
  { id: 11, name: 'Residencial Serra do Curral', slug: 'residencial-serra-do-curral', address: 'Rua Grão Mogol, 410 · Sion · Belo Horizonte', latitude: -19.9386, longitude: -43.9343 },
  { id: 12, name: 'Edifício Mirante da Pampulha', slug: 'edificio-mirante-da-pampulha', address: 'Av. Otacílio Negrão de Lima, 2.200 · Pampulha · Belo Horizonte', latitude: -19.8516, longitude: -43.9776 },
  { id: 13, name: 'Condomínio Jardim das Mangabeiras', slug: 'condominio-jardim-das-mangabeiras', address: 'Rua Uberlândia, 95 · Mangabeiras · Belo Horizonte', latitude: -19.9512, longitude: -43.9156 },
  { id: 14, name: 'Residencial Vale do Sereno', slug: 'residencial-vale-do-sereno', address: 'Alameda da Serra, 310 · Vale do Sereno · Nova Lima', latitude: -19.9751, longitude: -43.9349 },
];

export const equipe = {
  id: 7,
  name: 'Paula Teixeira',
  first_name: 'Paula',
  email: 'paula.teixeira@exemplo.com.br',
  photo: null,
  role: { slug: 'operator', name: 'Operador' },
  two_factor_enabled: true,
  can_see_team: true,
  can_attend_sac: true,
};

/** "AAAA-MM-DD HH:MM:SS" no horário de Brasília (como a API manda), contando de 29/11/2026 9h12. */
export function quando(minutosAtras) {
  const d = new Date(Date.UTC(2026, 10, 29, 12, 12) - minutosAtras * 60000 - 3 * 3600000);
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getUTCFullYear()}-${p(d.getUTCMonth() + 1)}-${p(d.getUTCDate())} ${p(d.getUTCHours())}:${p(d.getUTCMinutes())}:00`;
}

/** "AAAA-MM-DD" de hoje mais n dias. */
export function dia(n = 0) {
  return quando(-n * 1440).slice(0, 10);
}

export function sessao() {
  return { token: 'token-ficticio-dos-prints', expires_at: '2027-02-27T09:12:00-03:00', idle_days: 30 };
}

/** Preenche o login (identidade + senha) e entra. */
export async function entrar(page, identidade = 'paula.teixeira@exemplo.com.br', botao = 'Entrar') {
  const inputs = page.locator('input');
  await inputs.first().waitFor({ timeout: 15000 });
  await inputs.nth(0).fill(identidade);
  await inputs.nth(1).fill('Senha-ficticia-1');
  await page.getByText(botao, { exact: true }).last().click();
  await page.waitForTimeout(1800);
}
