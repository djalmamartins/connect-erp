# ADR 0816 — Fotos de depoimento protegidas e marcadas "DP" na Biblioteca de mídia (ERP 1.11.5)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0814 (importação do site antigo), ADR 0604 (depoimentos reais)

## Contexto

Depois da importação do site antigo, o Djalma apagou em Studio › Mídia fotos que estavam nos depoimentos: a conferência
de uso (`Studio::mediaUsage`) não olhava a tabela `brief`, então a foto aparecia como Livre. Ele pediu "Em uso" para o
blog e "DP" para depoimentos.

## Decisão

- `mediaUsage` inclui `brief.cover` (depoimentos) e devolve quantos usos são de depoimento.
- Selo na Biblioteca: "DP" (só depoimento), "Em uso · DP" (depoimento e outro lugar), "Em uso" ou "Livre". Foto em uso,
  inclusive DP, não é apagada (um a um ou em lote).
- Cada tabela é conferida à parte; falha numa tabela fica no log e não zera as outras. Sem banco, trata como em uso.
- As fotos apagadas voltam com `php tools/hosting/importar-blog-antigo.php --antigo=... --aplicar`, que copia só o que falta.
- `VERSION_ERP = "1.11.5"`, migration `20261210_2240`.
