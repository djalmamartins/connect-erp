# ADR 0692 — Ícones e aberturas novos dos apps Meu Dia e SAC (e ícone do Morador)

- **Status:** Aceito
- **Data:** 28/11/2026

## Contexto
Em 28/11/2026 o Djalma pediu ícones próprios para os apps da equipe, com o floral da Connect no fundo, e uma
abertura animada em cada um. Até aqui os dois usavam a opção A de 26/11 (só a marca Connect na cor do app).
O ícone de um app não anima no iPhone nem no Android; a animação entra na abertura do app.

## Decisão
- **Meu Dia:** fundo azul `#1b4d8c` com o floral da Connect em branco bem suave e o check branco. O check é o
  mesmo desenho do aviso de sucesso do ERP (ADR 0120, `NOTICE_ICONS.success` em `erp.js`).
- **Abertura do Meu Dia:** a mesma animação do aviso "Salvo" do ERP (a logo se apaga pela haste, vira bolinha e
  desenha o check), em branco no azul com o floral, depois aparece "Meu Dia". O SVG do ERP foi convertido numa folha
  de 60 quadros (`assets/intro-check-frames.png`, 10×6, 30 por segundo); `src/lib/introFrames.ts` faz a folha
  pular de quadro em quadro com o driver nativo, sem biblioteca nova.
- **SAC:** fundo cinza `#eceeed` com o floral da Connect em branco, traço fino, e o fone dourado `#9a7614` do Help
  Desk (`helpdesk-widget`) na frente.
- **Abertura do SAC:** a marca dourada da Connect aparece (igual à tela nativa), gira e some; o fone entra com um
  pulinho e aparece "SAC".
- As duas aberturas seguem a do app do morador: a tela nativa (`expo-splash-screen`) mostra a mesma imagem do
  primeiro quadro, some quando a animação desenha, e "Reduzir movimento" vira só um esmaecer.
- **Morador** (`apps/morador`): fundo branco só com a marca dourada da Connect `#c5a131`, sem floral (escolha do
  Djalma depois de ver a prévia com floral verde). A abertura do morador não muda.
- **Talk** (outro projeto, no Raspberry Pi): cinza com floral cinza mais escuro e "Talk" em grafite `#3b403d`.
  Os arquivos ficam em `/mnt/project-files/icones-apps/morador-talk/final/talk/` para aplicar lá.
- Fontes das imagens: `/mnt/project-files/icones-apps/meu-dia-check/fonte/` e `.../sac-fone/fonte/`.

## Consequências
- Ícone e tela nativa só mudam num build novo (EAS); no Expo Go aparece a abertura animada.
- Nenhuma mudança no servidor, na API ou no banco.
