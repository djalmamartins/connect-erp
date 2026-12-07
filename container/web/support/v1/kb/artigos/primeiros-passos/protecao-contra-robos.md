---
codigo:
titulo: Proteção contra robôs e senhas vazadas
resumo: Por que o login e os formulários do site às vezes pedem uma confirmação de que você não é um robô, por que algumas senhas são recusadas e o que fazer quando aparece "Muitos pedidos em pouco tempo".
categoria: primeiros-passos
rota: /login
menu:
icone: shield-checkmark-outline
situacao: guia
relacionados: entrar-no-sistema
palavras: robô, captcha, turnstile, cloudflare, não sou um robô, senha vazada, senha fraca, muitos pedidos, bloqueado, acesso recusado, ataque, segurança
rascunho: nao
---

## O que o sistema faz sozinho

O ERP, o Studio, o Help Desk, o app do morador e o site recebem todo dia visitas de robôs: programas que tentam senhas, procuram falhas ou copiam o conteúdo. O sistema separa a pessoa do robô sem pedir nada na maior parte das vezes:

- **Login, Esqueci a senha, Solicite sua proposta e Deixe a sua mensagem** têm uma conferência invisível. Quando está ligada, a Cloudflare pode mostrar uma caixa **Confirme que você é humano** por um segundo. Basta esperar ou marcar a caixa e enviar.
- **Senha errada várias vezes** trava aquela conta por 15 minutos, mesmo que o robô troque de computador. A verificação em duas etapas segura quem acertar a senha.
- **Programas de ataque e robôs que copiam conteúdo para treinar inteligência artificial** não abrem o ERP, o app, o Studio nem a API.

## "Esta senha aparece em vazamentos de dados"

Ao criar ou trocar a senha, o sistema recusa as senhas que os robôs testam primeiro: as mais comuns (como 12345678 e Senha123) e as que já apareceram em vazamentos de outros sites. A conferência usa só os 5 primeiros caracteres de um código da senha, então **a sua senha nunca sai do servidor**.

Escolha uma frase que só você saiba, com 12 caracteres ou mais, por exemplo três palavras e um número. Não use a mesma senha de outro site.

## "Muitos pedidos em pouco tempo"

Aparece quando o mesmo computador faz pedidos demais em 5 minutos, o que uma pessoa usando o sistema não alcança. Espere alguns minutos e tente de novo. Se acontecer no uso normal, por exemplo com muita gente no mesmo escritório, avise o suporte com o horário.

## "Acesso recusado" logo ao abrir

O endereço de internet foi bloqueado por uma hora porque pediu páginas que só robôs procuram. Espere uma hora ou use outra rede, como o 4G do celular, e avise o suporte.
