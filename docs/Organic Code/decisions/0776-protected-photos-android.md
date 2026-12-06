# ADR 0776 — Fotos protegidas baixadas com o login antes de mostrar (Android)

- Status: Aceito
- Data: 06/12/2026
- Versões: ERP 1.9.41, app do morador 1.5.1, Meu Dia 1.5.1

## Contexto

Djalma viu nos logs da ponte do celular um 401 ao "lançar foto" pelo Android (Expo Go). No iPhone a foto
aparecia; no Android o app dizia "foto salva", mas ficavam as iniciais.

- CONFIRMADO: o envio (`POST /resident/profile/photo`) passa nos dois celulares; o `expo/fetch` manda o
  `Authorization` também no multipart (conferido em `expo/src/winter/fetch` do SDK 58) e o servidor lê o
  cabeçalho pelo `.htaccess` (ADR 0303).
- CONFIRMADO: o que dá 401 é o `GET` da imagem. O `<Image>` recebia `{ uri, headers: { Authorization } }`;
  no iPhone o cabeçalho vai, no Android (Expo Go) a imagem sai sem ele.
- INFERIDO: o mesmo acontecia nas fotos da vistoria do Meu Dia (`GET /inspections/{id}/photos/{photo}`),
  que usam o mesmo padrão. Os outros apps não mostram imagem protegida (miniaturas da equipe vêm de
  `/storage/images/cache`, públicas, ADR 0704).

## Decisão

`src/lib/protectedImage.ts` (morador e Meu Dia): quando a fonte da imagem é da internet e leva o
`Authorization`, o app baixa o arquivo com `File.downloadFileAsync(..., { headers })` (o mesmo caminho que
já funciona para o boleto em PDF no Android), guarda no cache do app com um nome fixo por endereço e o
`<Image>` abre o arquivo local. Uma vez por endereço enquanto o app está aberto; falha (401, rede) tenta de
novo na próxima vez. Na prévia web, `fetch` com o cabeçalho e `blob:`.

- Morador: `Avatar` usa `useProtectedImage`; enquanto baixa ou se falhar, ficam as iniciais.
- Meu Dia: `PhotoStrip` usa `ProtectedPhoto` (miniatura e tela inteira), com um quadro de espera.
- Servidor, ponte e `.htaccess` não mudam. A foto continua protegida pelo token; nada fica público.

## Consequências

- App novo que mostre imagem protegida: copiar `protectedImage.ts` em vez de passar `headers` ao `<Image>`.
- As fotos ficam no cache do app (o sistema pode apagar quando precisar de espaço); a foto do perfil muda de
  arquivo a cada versão (`?v=`).
- Testes: `__tests__/protectedImage.test.ts` nos dois apps (quando baixar, nome do arquivo, cabeçalho
  enviado, 401 tenta de novo). Pendente: conferência no Android real pelo Djalma.
