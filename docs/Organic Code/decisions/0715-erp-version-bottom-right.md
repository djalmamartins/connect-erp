# 0715 — Versão do sistema no canto inferior direito do ERP

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** 0713 (logo maior no menu), Studio > Versões (`movesos_versions`), identidade do ERP (08/11).

## Contexto

O Djalma viu prévias de outras cores para o ERP (verde mais claro, versão clara e grafite com dourado) e
decidiu manter as cores atuais e a logo maior (ADR 0713). Pediu também que o canto inferior direito da tela
mostre a versão do sistema, só com a palavra "Versão" e o número, para saber em qual versão o ERP está.
A partir da 1.0.0, melhorias levam a 1.1.0 e correções a 1.1.1.

O código tinha `VERSION_ERP = "ALFA"` e o Studio já guarda versões por produto em `movesos_versions`.

## Decisão

- `VERSION_ERP` passa a `1.0.0` (`source/Boot/Settings.php`). Formato obrigatório `maior.menor.correção`.
- `erp_version()` (`source/Boot/Helpers.php`) mostra a maior entre a versão do código e a versão `current`
  do produto `erp` publicada em Studio > Versões, desde que esta esteja no formato `1.2.3` (o "ALFA" antigo
  é ignorado). Sem a tabela, vale a do código. `erp_version_pick()` faz a escolha e tem teste.
- O layout do ERP (`default.php`) mostra `Versão 1.0.0` fixo no canto inferior direito (`.erp-version`):
  texto pequeno em cinza (#65746d sobre branco 85%, contraste acima de 4,5:1), sem pegar clique.
- Não aparece na impressão/PDF (`?imprimir=1` e `@media print`) nem em telas menores que 768 px,
  onde cobriria o conteúdo.
- Artigo "Como pedir ajuda" ganha a seção "Qual é a versão do sistema".

## Consequências

- A cada entrega que mude o ERP, subir `VERSION_ERP` (melhoria: 1.1.0; correção: 1.1.1) ou publicar a versão
  em Studio > Versões. Se o Studio publicar uma versão maior que a do código, ela prevalece.
- Só leitura no banco; nenhuma rota, permissão ou migration nova. `erp.min.css` regerado.
