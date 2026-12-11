---
codigo: AP-018
titulo: Assembleia Virtual
resumo: Criar a assembleia com a pauta, convocar pelo edital, abrir, registrar a presença por unidade, gerar a lista de presença (para assinar ou online), encerrar com a ata ou cancelar.
categoria: comunicacao
rota: /comunicacao/assembleia-virtual
menu: Comunicação > Canais > Assembleia Virtual
icone: people-outline
situacao: funciona
relacionados: votacao, listagem-de-presencas, parecer
palavras: assembleia virtual, assembleia, AGO, AGE, edital, pauta, presença, procuração, ata, AP-018, urgência, emergência, segunda chamada, editar, edital retificado, lista de presença, assinatura, Google Meet, Meet, online, tempo de chamada, enquete, WhatsApp, grupo, Connect Talk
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
2. Informe a **primeira convocação** e, se quiser, a **segunda**: pelo menos **15 minutos** depois na assembleia **virtual** e **30 minutos** na presencial e na híbrida.
3. Precisa reunir os condôminos às pressas? Marque {{Convocação de urgência}} e escreva o **motivo**. Ela é só para assembleia **extraordinária** e usa o prazo curto do cadastro do condomínio (1 dia, se ninguém mudou). O motivo sai em destaque no edital.
4. Monte a **pauta**: cada item tem o assunto, a **base do voto** (fração ideal ou uma unidade, um voto) e o **quórum** (maioria simples dos votos, maioria absoluta do condomínio, dois terços ou unanimidade). Use {{Adicionar item}} para até 20 itens.
5. Clique em {{Criar rascunho}}. A tela abre o detalhe da assembleia.

## Do edital à ata

1. **Edital:** no rascunho, o cartão **Edital de convocação** já traz o texto formal (saudação, tipo da assembleia, data e horários por extenso, local ou link, pauta e a observação da procuração). Ajuste no editor e clique em {{Salvar o edital}}; {{Ver o PDF}} mostra o edital em papel timbrado.
2. **Convocar:** {{Convocar}} publica o edital como comunicado no app e no portal do morador. O edital sai com a antecedência do cadastro do condomínio (8 dias, se ninguém mudou; na urgência, 1 dia). Se der erro, a mensagem aparece no cartão com o botão {{Editar a assembleia}}: corrija e convoque de novo.
3. **Abrir:** a partir do horário da primeira convocação, {{Abrir a assembleia}}.
4. **Presença:** em **Registrar presença**, escolha a unidade e quem está presente. Por procuração, marque {{Por procuração}} e escolha o arquivo da procuração, enviado antes em [[Documentos > Disco Virtual]]. Unidade com conta vencida em aberto fica presente, mas **não vota** (Código Civil, art. 1.335, III).
5. **Votar:** vote cada item em [Votação](artigo:votacao).
6. **Encerrar:** com todos os itens apurados, {{Encerrar e gerar a ata}}. A ata fica guardada com um código de conferência (SHA-256) e não muda mais.
7. **Ata em PDF:** no cartão **Ata**, escreva em **Observações e o que foi tratado** o que a mesa registrou (falas, orçamentos apresentados) e clique em {{Salvar o texto da ata}}. {{Ver o PDF}} gera a ata em papel timbrado, com o texto gerado, as observações, o código SHA-256 e as linhas de assinatura do presidente da mesa e do secretário(a). Depois de assinada, guarde a ata em [[Documentos > Disco Virtual]], pasta **Atas**.

> As observações ficam fora do código de conferência: ele pode ser ajustado sem mudar a ata gerada.

Rascunho e assembleia convocada podem ser canceladas em {{Cancelar a assembleia}}, com o motivo. O edital que ainda não saiu é cancelado junto.

## Lista de presença

O cartão **Lista de presença** aparece em toda assembleia que não foi cancelada.

**Presencial (e a parte presencial da híbrida):** clique em {{Lista para assinar}}. Sai um PDF em papel timbrado com os dados da assembleia no alto (título, primeira e segunda convocação e local) e uma linha para cada proprietário e inquilino de cada unidade, com o espaço da assinatura. Unidade sem morador cadastrado sai com a linha em branco, e no fim há linhas para procuradores. Imprima antes e leve para a assembleia.

**Online (virtual e híbrida):** o mesmo cartão monta a **lista de presença online**, no modelo da ata. Ele abre depois de **convocar** a assembleia; não precisa abrir no sistema.

1. Em **Adicionar participante**, escolha em **Quem participou** o morador (proprietário ou inquilino, com a unidade). Para um procurador, escolha **outra pessoa** na unidade e digite o nome e o CPF.
2. Preencha a **Data**, a **Hora de entrada**, o **Tempo de chamada** (01:28:27, ou só os minutos, como 88) e a **Votação** (Sim, Não ou em branco). Clique em {{Adicionar}}. Repita para cada pessoa.
3. Na tabela, troque a **Votação** ou a **Unidade** de uma linha a qualquer momento; o lixo tira a linha. Votação em branco usa o voto registrado no sistema, quando houver.
4. {{Lista de presença online}} gera o PDF em papel timbrado: Unidade, Nome (com Proprietário, Inquilino ou Procurador(a) quando há mais de um), Documento, Data, Hora, Tempo de chamada e Votação, com as assinaturas da mesa. Unidade em que ninguém participou continua na lista, em branco. {{Download}} baixa a mesma lista em PDF, Excel ou CSV.
5. Com a assembleia aberta, {{Registrar presença das unidades}} registra a presença das unidades da lista que ainda não estavam presentes, com a regra do voto de sempre.

>? **Importar do Google Meet (opcional):** nas contas Google Workspace que recebem o relatório de presença do Meet por e-mail, baixe a planilha em CSV e use {{Importar do Google Meet (opcional)}}. Cada pessoa é ligada ao morador pelo e-mail ou pelo nome; confira o que ficou **Sem unidade**. Importar de novo troca só as linhas que vieram do Meet; as adicionadas à mão ficam.

## Editar a assembleia

Abra a assembleia e clique em {{Editar a assembleia}}. O formulário vem preenchido, com a pauta.

- **Rascunho:** mude o que precisar. Nada é publicado. Se você tinha ajustado o texto do edital à mão, confira o texto depois.
- **Convocada:** só o **título** muda sem novo edital. Mudar a data, o horário, o local, o formato, o tipo, a urgência ou a pauta pede uma **nova convocação de todos**: o sistema cancela o edital anterior e publica um **edital retificado**, que diz o que mudou. A data precisa respeitar de novo o prazo do condomínio, contado de hoje.
- **Aberta, encerrada ou cancelada:** não muda. A assembleia segue a pauta do edital; para tratar outro assunto, convoque outra.

## Enquetes do WhatsApp (prova)

Quando a equipe cria uma enquete num grupo do WhatsApp pelo **Connect Talk** (menu Grupos, botão Enquete) e liga a enquete a esta assembleia, ela aparece aqui no card **Enquetes do WhatsApp**, também na tela [Parecer](artigo:parecer).

- O card mostra a pergunta, o grupo, quem criou, o item da pauta (se escolhido) e o placar com o último voto de cada pessoa.
- Em **Histórico dos votos** fica cada voto e cada troca de voto, com a hora, o nome no WhatsApp, o telefone, a unidade (quando o telefone está no cadastro do condomínio) e um código de conferência.
- É um **registro de prova**: não entra na apuração oficial da assembleia, porque o WhatsApp não confirma a unidade de quem votou, a presença nem a procuração. A votação oficial continua em [Votação](artigo:votacao).
- Nada do histórico pode ser apagado ou editado no ERP.

## O que diz a lei

- O Código Civil **não fixa** quantos dias antes sai o edital nem quanto tempo a segunda chamada espera: vale a **convenção** do condomínio (art. 1.334). Por isso os prazos ficam no [cadastro do condomínio](artigo:condominios).
- A assembleia só pode deliberar se **todos** os condôminos forem convocados (art. 1.354). Por isso mudar a data ou a pauta depois de convocar gera um edital novo.
- A assembleia virtual é permitida se a convenção não proibir, e o edital explica como entrar, falar e votar (art. 1.354-A, Lei 14.309/2022).
- A convocação de urgência só é segura se a convenção prevê prazo curto. Sem isso, um condômino que não conseguiu participar pode pedir a anulação: deixe o motivo bem claro.

## Quem pode usar

Ver e gerar as listas de presença exige a permissão **erp.assemblies.view**; criar, abrir, registrar presença, montar a lista online e encerrar, **erp.assemblies.manage**. Convocar e editar a assembleia convocada mudando o edital também exigem **erp.announcements.manage**, porque publicam um comunicado. Cada pessoa só vê os condomínios vinculados à própria conta, e toda mudança fica na auditoria.
