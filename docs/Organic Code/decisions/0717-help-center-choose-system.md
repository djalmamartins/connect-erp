# 0717 — Central de Ajuda: escolher o sistema antes dos assuntos

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11 (13h47), thread "Completar a Central de Ajuda": em "Explore por assunto", escolher antes
  o tipo de aplicativo (ERP, morador e outros), como categorias, para achar a dúvida mais rápido.
- Usa: ADR 0141 (Central de Ajuda), 0714 (base completa com apps, site, SAC, Studio e Talk).

## Decisão

- Na página inicial de `/suporte`, acima dos cartões de "Explore por assunto", fica uma linha de botões com os
  sistemas: Todos, ERP, App do morador, Portaria, Ponto, Leituras, Meu Dia, SAC, Studio, Talk e Site. Aparece só o
  sistema que tem tutorial.
- A ligação entre categoria e sistema fica em `source/Services/Help/Systems.php`. Categoria que não está na lista é
  do ERP (as áreas da equipe: primeiros passos, financeiro, cobrança etc.). SAC junta "App do SAC" e "SAC por dentro".
- Cada botão é um link `/suporte?sistema=<chave>#assuntos`: funciona sem JavaScript (o servidor esconde os outros
  cartões) e pode ser enviado a alguém. Com JavaScript (`support.js`), filtra na hora, sem recarregar, e atualiza o
  endereço. No celular a linha rola para o lado.

## Consequências

- Categoria nova de outro sistema precisa entrar em `Systems::LIST`, senão aparece no ERP.
