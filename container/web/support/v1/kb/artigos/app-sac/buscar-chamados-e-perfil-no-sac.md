---
codigo:
titulo: Buscar um chamado e o perfil no app do SAC
resumo: Como achar um chamado pelo assunto ou pelo protocolo SAC ou OCO na aba Buscar do app Connect SAC, filtrar pela situação e usar o Perfil para abrir o Meu Dia, ver os avisos e sair do aparelho.
categoria: app-sac
rota:
menu: App do SAC > Buscar
icone: search-outline
situacao: guia
relacionados: a-fila-do-app-do-sac, atender-um-chamado-pelo-celular
palavras: buscar, protocolo, SAC, OCO, assunto, situação, perfil, sair, avisos, notificação
rascunho: nao
---

```tela app-sac-buscar
app: sac
rota: /buscar
legenda: Buscar chamado
1: input >> nth=0 | Assunto ou protocolo
2: text="Todas" | Filtro pela situação
```

## Passo a passo

1. Toque na aba **Buscar**.
2. Digite pelo menos 2 letras do **assunto** ou o **protocolo** (por exemplo, SAC202611290004 ou OCO202611290002).
3. Ou escolha uma **situação** (Aberto, Em atendimento, Aguardando cliente, Resolvido, Fechado).
4. A palavra buscada aparece marcada em amarelo em cada chamado achado. Toque no chamado para abrir.

As últimas buscas ficam guardadas neste celular em **Buscas recentes**: toque numa para buscar de novo.

## Perfil

Em **Perfil** ficam a sua foto, o seu nome e o seu papel, e uma lista de opções:

- **Aparecer no balão do site**: liga ou desliga o seu primeiro nome no balão de atendimento do site.
- **Abrir com Face ID** (ou digital, no Android): você continua conectado e o app pede o rosto ou a digital ao abrir e ao voltar depois de 5 minutos fora, sem digitar a senha. O app também oferece isso logo depois de entrar.
- **Avisos no celular**: chamado novo, resposta de quem pediu e chamado passado para você. Toque para abrir os ajustes de notificação do celular.
- {{Abrir o Meu Dia}} e a **versão do app**.

{{Sair deste aparelho}} desliga o app neste celular. Se a trava pedir Face ID e você preferir a senha, toque em **Entrar com e-mail e senha**.
