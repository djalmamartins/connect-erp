---
codigo: AP-018
titulo: Assembleia Virtual
resumo: Criar a assembleia com a pauta, convocar pelo edital, abrir, registrar a presença por unidade, encerrar com a ata ou cancelar.
categoria: comunicacao
rota: /comunicacao/assembleia-virtual
menu: Comunicação > Canais > Assembleia Virtual
icone: people-outline
situacao: funciona
relacionados: votacao, listagem-de-presencas, parecer
palavras: assembleia virtual, assembleia, AGO, AGE, edital, pauta, presença, procuração, ata, AP-018
rascunho: nao
---

## Para que serve

Aqui a assembleia nasce e anda até a ata: **rascunho** com a pauta, **convocada** com o edital publicado, **em andamento** com a presença das unidades e **encerrada** com a ata gerada. Ela pode ser presencial, virtual ou híbrida. A votação dos itens fica em [Votação](artigo:votacao).

## Onde fica

No menu lateral, abra [[Comunicação > Canais > Assembleia Virtual]].

```tela assembleia-virtual
rota: /comunicacao/assembleia-virtual
condominio: residencial-jardim-das-acacias
legenda: Tela Assembleia Virtual
1: menu | Assembleia Virtual no menu lateral
2: main [data-erp-assemblies] | Nova assembleia e a lista das assembleias
```

## Criar a assembleia

>! A assembleia é de **um condomínio**. Escolha o condomínio na barra superior; com "Todos os condomínios", a tela só mostra a lista.

1. Em **Nova assembleia**, preencha o título, o tipo (ordinária ou extraordinária), o formato e o local ou o link da sala.
2. Informe a **primeira convocação** e, se quiser, a **segunda** (pelo menos 30 minutos depois).
3. Monte a **pauta**: cada item tem o assunto, a **base do voto** (fração ideal ou uma unidade, um voto) e o **quórum** (maioria simples dos votos, maioria absoluta do condomínio, dois terços ou unanimidade). Use {{Adicionar item}} para até 20 itens.
4. Clique em {{Criar rascunho}}. A tela abre o detalhe da assembleia.

## Do edital à ata

1. **Edital:** no rascunho, o cartão **Edital de convocação** já traz o texto formal (saudação, tipo da assembleia, data e horários por extenso, local ou link, pauta e a observação da procuração). Ajuste no editor e clique em {{Salvar o edital}}; {{Ver o PDF}} mostra o edital em papel timbrado.
2. **Convocar:** {{Convocar}} publica o edital como comunicado no app e no portal do morador. O edital sai com pelo menos 8 dias de antecedência da primeira convocação.
3. **Abrir:** a partir do horário da primeira convocação, {{Abrir a assembleia}}.
4. **Presença:** em **Registrar presença**, escolha a unidade e quem está presente. Por procuração, marque {{Por procuração}} e escolha o arquivo da procuração, enviado antes em [[Documentos > Disco Virtual]]. Unidade com conta vencida em aberto fica presente, mas **não vota** (Código Civil, art. 1.335, III).
5. **Votar:** vote cada item em [Votação](artigo:votacao).
6. **Encerrar:** com todos os itens apurados, {{Encerrar e gerar a ata}}. A ata fica guardada com um código de conferência (SHA-256) e não muda mais.
7. **Ata em PDF:** no cartão **Ata**, escreva em **Observações e o que foi tratado** o que a mesa registrou (falas, orçamentos apresentados) e clique em {{Salvar o texto da ata}}. {{Ver o PDF}} gera a ata em papel timbrado, com o texto gerado, as observações, o código SHA-256 e as linhas de assinatura do presidente da mesa e do secretário(a). Depois de assinada, guarde a ata em [[Documentos > Disco Virtual]], pasta **Atas**.

> As observações ficam fora do código de conferência: ele pode ser ajustado sem mudar a ata gerada.

Rascunho e assembleia convocada podem ser canceladas em {{Cancelar a assembleia}}, com o motivo. O edital que ainda não saiu é cancelado junto.

## Quem pode usar

Ver exige a permissão **erp.assemblies.view**; criar, abrir, registrar presença e encerrar, **erp.assemblies.manage**. Convocar também exige **erp.announcements.manage**, porque publica um comunicado. Cada pessoa só vê os condomínios vinculados à própria conta, e toda mudança fica na auditoria.
