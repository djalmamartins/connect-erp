# 0748 — Papel timbrado padrão da Connect em tudo que o sistema imprime (ERP 1.9.6)

- Status: Aceito
- Data: 02/12/2026
- Origem: pedido do Djalma (02/12/2026) na conversa "Criar papel timbrado da Connect": escolheu o modelo B sem a faixa
  verde, com fio dourado mais fino, só razão social e CNPJ no alto, a marca clarinha no fundo, telefone e e-mail no
  rodapé e o nome no rodapé na cor padrão, e pediu que esse seja "o padrão de todo o sistema", inclusive relatórios e
  checklist. Aprovou a prévia antes da mudança no sistema.
- Relacionadas: ADR 0174 (Livro caixa), ADR 0314 (modelo 3 das listas), ADR 0635 (base única de relatório), ADR 0652
  (prestação de contas em retrato), ADR 0735 (comunicado, edital e ata em papel timbrado), ADR 0646 (e-mails brancos com
  logo dourada).

## Contexto

Cada documento impresso tinha o seu cabeçalho: faixa verde-escura com borda dourada grossa (Imprimir do ERP, Livro
caixa, prestação de contas pelo link, vistoria, recibo e edital do app), cabeçalho preto do modelo 3 (listas,
comunicado, prestação de contas) ou só uma linha de texto (certidão de débitos). O rodapé variava entre só o site e a
página, ou o nome do documento e a página. O Djalma aprovou um papel timbrado único, primeiro em Word
(`/mnt/project-files/papel-timbrado/v2/`), e pediu o mesmo em todo o sistema.

## Decisão

1. `Source\Support\Letterhead` é a fonte única do papel timbrado:
   - **Cabeçalho** (`head()` + `css()`): logo dourada à esquerda; à direita só a razão social (verde-escuro, negrito) e o
     CNPJ (cinza); fio dourado fino (#c5a131, 0,6 pt) embaixo.
   - **Marca** (`mark()`/`markHtml()`): o "pino" da logo em SVG dourado com 9% de opacidade, no canto de baixo à direita,
     repetido em cada página (position: fixed no dompdf e na impressão do navegador).
   - **Rodapé** (`footer()` no dompdf, `stamp()` no FPDI, `footerLines()` no HTML): fio dourado fino e três linhas em
     cinza: razão social · CNPJ; endereço; telefone · e-mail · site; "Página N" à direita.
   - Dados: razão social, CNPJ, endereço e site de `ListDocument::issuer()` (Studio > Configurações, com a reserva do
     código). Telefone (31) 97147-2258 (o do Studio vale quando preenchido) e e-mail sac@connectcondominios.com.br,
     informados pelo Djalma em 02/12 (ele ditou "saque@"; entendido como sac@).
2. Usam o papel timbrado: listas em PDF (`ListDocument`, o Excel não muda), comunicado/edital/ata
   (`LetterheadDocument`), prestação de contas (`AccountabilityDocument`, inclusive nas páginas dos comprovantes
   juntados), Livro caixa, PDF da prestação de contas pelo link, relatório de vistoria, certidão de débitos, o Imprimir
   do ERP (`components/report/head.php` e `sheet.php`) e o recibo e o edital do app do morador (`print.php`).
3. Margem de baixo dos PDFs passa a 80 px (`Letterhead::BOTTOM_MARGIN_PX`) para o rodapé de três linhas; a lista em
   PDF continua com 17 linhas por folha deitada.
4. Fica de fora a carta de cobrança pelo Correio (ADR 0317/0319): modelo próprio com fundo floral e a janela do
   envelope, aprovado à parte.
5. `LetterheadTest` impede a volta da faixa verde-escura nos documentos impressos.

## Consequências

- Uma mudança de telefone, e-mail ou desenho do papel timbrado se faz em um lugar só.
- Os prints da Central de Ajuda que mostram a folha de impressão precisam ser regerados no Mac.
- Sem migration de dados; só a linha da versão 1.9.6 em Studio > Versões.
