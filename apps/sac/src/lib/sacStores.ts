import { offlineCopy } from './offlineCopy';
import { outboxStorage } from './outbox';

/** Arquivos do SAC sem internet (ADR 0791): caixa de saída com as fotos e cópia das telas. Apagados ao sair. */
export const sacOutbox = outboxStorage('sac-caixa-de-saida.json', 'sac-fotos-guardadas');
export const sacCopies = offlineCopy('sac-copia.json', 40);
