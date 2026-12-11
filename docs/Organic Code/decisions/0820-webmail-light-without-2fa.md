# ADR 0820 — Webmail claro e sem verificação em duas etapas (Webmail 1.1.0)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0720 (webmail da Connect)

## Contexto

Djalma (10/12), depois de usar o webmail em produção: tirar a verificação em duas etapas e melhorar o visual, que
"ficou muito simplesinho", com botões encostando uns nos outros e sem precisar ser todo verde. Mandou uma referência
de caixa de três colunas clara (azul trocado por verde). Viu duas prévias (A clara, B com a faixa verde do ERP) e
escolheu a **A**.

## Decisão

- Duas etapas desligadas: `twofactor_gauthenticator` sai de `$config['plugins']` no modelo. O plugin continua sendo
  baixado e configurado pelo `instalar.sh`, só para religar fácil. Na produção a linha foi tirada à mão em 10/12, com
  cópia antes. Fica o limite de 3 tentativas de senha, sessão de 30 minutos e HTTPS.
- Tema `connect` (só CSS, `styles.less`): menu da esquerda branco, pastas em cinza-claro, e-mail selecionado em verde
  cheio com letra branca, verde também em Criar e-mail e no contador; barra de botões com espaço entre eles
  ("Responder a todos" inteiro, setas dos menus visíveis); ações do mouse na lista no lugar da data; fonte Inter do ERP
  (arquivos em `skin/connect/fonts`, licença SIL OFL) também no texto do e-mail. A tela de entrada não muda.

## Consequências

- Risco aceito pelo Djalma: quem tiver a senha de uma caixa entra sem o código do celular.
- Central de Ajuda: o artigo "Entrar no E-mail Connect" perde a parte das duas etapas.
- `VERSION_WEBMAIL = "1.1.0"`, migration `20261211_0030_versions_webmail_1_1_0`.

## Atualização (11/12/2026)

- Tela de entrada com a foto de pôr do sol sobre a cidade que o Djalma mandou (`images/fundo-login.jpg`, JPG
  progressivo de 1672×941). A sombra deixou de ser verde: escurece em azul-noite só atrás do texto da esquerda e um
  pouco embaixo, para o céu e as luzes da cidade aparecerem. Texto com sombra leve para ler sobre o céu claro.
- Licença da foto: fornecida pelo Djalma; conferir o direito de uso (checklist legal) se ela vier de banco de imagens.
