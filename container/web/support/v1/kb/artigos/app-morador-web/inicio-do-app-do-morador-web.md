---
codigo:
titulo: Início do app web: em aberto, atalhos e avisos
resumo: O que aparece no Início do app do morador no computador: o valor em aberto e o próximo vencimento, os atalhos, os avisos (sino) e a busca.
categoria: app-morador-web
rota:
menu: App do morador web > Início
icone: home-outline
situacao: guia
relacionados: app-do-morador-web, boletos-e-pix-no-app-web, inicio-do-app-do-morador
palavras: início, em aberto, vencimento, atalhos, avisos, sino, notificações, buscar, trocar unidade
rascunho: nao
---

```tela app-web-inicio-resumo
rota: /!/app/
sessao: morador
legenda: Início
1: text=Em aberto >> nth=0 | Quanto a unidade tem em aberto e o próximo vencimento
2: text=Copiar código >> nth=0 | Copia a linha digitável do boleto
3: .app-main >> text=Reservas >> nth=0 | Atalhos para os serviços mais usados
4: text=Notificações >> nth=0 | Os avisos mais recentes
```

## O que aparece

- **Em aberto**: o valor que a unidade deve e o **próximo vencimento**. Com conta vencida, o valor vencido aparece em destaque.
- **2ª via do boleto** e **Copiar código**: abrem o boleto ou copiam a linha digitável sem sair do Início.
- **Atalhos**: Boletos, Reservas, Chamados, Autorizar entrada, Documentos e Prestação de contas.
- **Notificações**: encomenda na portaria, visita prevista, comunicado novo, assembleia convocada. Os novos têm a marca **NOVO**.

## Avisos e busca

- O **sino** no alto mostra quantos avisos novos há. Clique para ver todos. Em **Perfil > Avisos** você vê a lista completa.
- A **busca** procura em comunicados, documentos e encomendas. Ex.: digite "caixa d'água" para achar o comunicado da limpeza.

## Mais de uma unidade

Quem tem mais de uma unidade vê, no alto, a lista **Unidade**. Escolha a unidade e o app passa a mostrar os boletos, reservas e chamados dela.
