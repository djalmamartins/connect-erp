import { offlineCopy } from './offlineCopy';

/**
 * Cópia sem internet do app Leituras (ADR 0790): a lista de prédios e os relógios de cada prédio no mês. Cabem 40
 * chaves (a lista e os prédios vistos ou baixados por último). Apagada ao sair da conta.
 */
export const copies = offlineCopy('leituras-copia.json', 40);

export const copyKey = {
  buildings: (competence: string) => `buildings:${competence}`,
  route: (condominiumId: number, competence: string) => `route:${condominiumId}:${competence}`,
  chosen: 'chosen',
};

/** Quantos prédios o app baixa sozinho para usar sem sinal, depois de carregar a lista com internet. */
export const PREFETCH_MAX = 30;
