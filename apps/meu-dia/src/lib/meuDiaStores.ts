import { offlineCopy } from './offlineCopy';
import { outboxStorage } from './outbox';

/** Arquivos do Meu Dia sem internet (ADR 0791): caixa de saída com as fotos da vistoria e cópia das telas. Apagados ao sair. */
export const meuDiaOutbox = outboxStorage('meu-dia-caixa-de-saida.json', 'meu-dia-fotos-guardadas');
export const meuDiaCopies = offlineCopy('meu-dia-copia.json', 30);
