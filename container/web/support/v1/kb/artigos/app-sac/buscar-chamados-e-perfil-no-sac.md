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
2: text=Todas as situações | Filtro pela situação
```

## Passo a passo

1. Toque na aba **Buscar**.
2. Digite pelo menos 2 letras do **assunto** ou o **protocolo** (por exemplo, SAC202611290004 ou OCO202611290002).
3. Ou escolha uma **situação** (Aberto, Em atendimento, Aguardando cliente).
4. Toque no chamado para abrir.

## Perfil

Em **Perfil** ficam o seu nome e o seu papel, o atalho {{Abrir o Meu Dia}} e os **avisos no celular**: chamado novo, resposta de quem pediu e chamado passado para você. Para desligar os avisos, use os ajustes de notificação do celular. {{Sair deste aparelho}} desliga o app neste celular.
