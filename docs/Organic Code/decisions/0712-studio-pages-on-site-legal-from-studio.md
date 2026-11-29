# 0712 — Páginas do Studio abrem no site; política e termos vêm do Studio

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma (29/11/2026): em Páginas do site, a ação de abrir mostrava a página dentro do Studio, e não no site;
  página criada no Studio não funcionava no site; a Política de Privacidade e os Termos de Uso do site eram diferentes
  dos do Studio. "Você podia atualizar isso para mim."
- Altera: ADR 0604 (o texto legal deixa de ficar só no código), ADR 0026 (links do Studio para o site).

## Contexto (CONFIRMADO no código)

- `components/pages/home.php` abria `url('/'.uri)`. No host do Studio (`studio.connect.lab`) isso é o próprio Studio,
  que não tem a rota e cai no erro do painel. O mesmo valia para "Visualizar" do blog e os links da Central de Ajuda.
- O site não tinha rota para as páginas do Studio: nenhuma página criada lá abria.
- `/politica-de-privacidade` e `/termos-de-uso` mostravam os textos de `pages/legal/*.php` (ADR 0604, 20/11/2026).
  As páginas do Studio com o mesmo endereço eram o texto genérico herdado do site anterior (importação moves-content),
  sem LGPD art. 18, prazos, cookies, encarregado nem foro do consumidor. A versão do ADR 0604 é a mais completa.

## Decisão

1. **Abrir no site.** `site_url()` (Helpers) monta o endereço do site a partir de qualquer host (no Studio troca
   `studio.` por `www.`). A lista e o formulário de páginas usam `SitePages::url()` com `target="_blank"`
   `rel="noopener"`; rascunho mostra o ícone apagado. Blog e Central de Ajuda no Studio também passam a usar `site_url`.
2. **Página do Studio no site.** Quando nenhuma rota fixa responde (404) a um GET `/{endereço}` no site, o `index.php`
   chama `Web::page()`, que abre a página publicada (status `post`, `post_at` já passado). Não há rota coringa, então
   nenhuma rota existente é encoberta. O Studio recusa endereços reservados (`SitePages::RESERVED`). Visitas somam sem
   mexer no `updated_at`. As páginas publicadas entram no `sitemap.xml`.
3. **Política e termos vêm do Studio.** `LegalPages` lê a página publicada do Studio; sem ela (rascunho, instalação
   nova, banco fora), vale o texto padrão `source/Services/Privacy/legal/*.html`, que é o de 20/11/2026. Marcações
   `{{empresa}}`, `{{identificacao}}` e `{{cookies-opcionais}}` são trocadas pelos dados de Configurações; link
   `#cookies` reabre o banner.
4. **Versão aceita na página.** Coluna `pages.legal_version`. `LegalDocuments::privacyVersion()`/`termsVersion()`
   substituem as constantes no aceite do app, no pedido de proposta e na Central de Privacidade. A versão só muda
   quando quem edita marca "Mudança importante" (vira a data do dia e todos aceitam de novo). Correção de escrita
   mantém a versão. O endereço é fixo e as duas páginas não podem ser excluídas.
5. **Prova do texto.** Tabela `legal_document_versions`: a cada gravação publicada com texto diferente, uma cópia
   (versão, título, conteúdo, sha256, quem, quando). Mudança de versão vai para a auditoria (`legal_document`).
6. **Sincronização (migration 20261129_1700).** O texto antigo do Studio fica como rascunho
   "... (texto antigo do Studio)" (`<uri>-texto-antigo`); a página recebe o texto de 20/11/2026 com versão
   `2026-11-20`, a mesma já aceita: ninguém precisa aceitar de novo. Sem página de termos, ela é criada. Só mexe em
   página sem `legal_version`, então não sobrescreve edição posterior. Idempotente; a `.down.sql` devolve o texto antigo.

## Consequências

- O que se edita no Studio é o que aparece no site, no app e nos e-mails que apontam para os dois endereços.
- Os textos continuam rascunho técnico para o advogado revisar (ADR 0604).
- PENDENTE: prints do artigo da Central de Ajuda (`paginas-do-site`, guia manual) quando o `prints.sh` cobrir o Studio.

## Testes

- Unitário `StudioSitePagesTest` (links do Studio para o site em nova aba, 404 que procura a página, reservados,
  texto padrão sem banco, marcações, migration com o mesmo texto padrão, proteção das páginas legais) e
  `PrivacyAndConsumerSiteTest` atualizado.
- Integração `LegalPagesStudioIntegrationTest` (migration guarda o antigo e publica o completo, reaplicar não
  duplica, versão do Studio vale e volta ao padrão no rascunho, histórico sem duplicar).
