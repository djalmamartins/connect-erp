---
codigo:
titulo: Checklist de chegada: a equipe toda num quadro
resumo: Tudo o que um condomínio precisa ter em ordem quando a Connect assume, num quadro da equipe: situação colorida, responsável, dia no Meu Dia, documento anexado (que pode ir para o app do morador) e conversa dentro de cada item.
categoria: condominios
rota: /condominios/{id}/checklist
menu: Condomínios > visão geral > Checklist de chegada
icone: clipboard-outline
situacao: funciona
relacionados: condominios, meu-dia, disco-virtual
palavras: contas fixas, copasa, cemig, gasmig, salários, fgts, inss, lançamento fixo, equipe do item, mais de uma pessoa, checklist, checklist de chegada, cnpj, convenção, regimento interno, ata de eleição, avcb, extintores, anexo, documento, documentos do prédio, app do morador, meu dia, responsável, protocolo, CHK, quadro, equipe, conversa
manual: sim
rascunho: nao
---

O checklist de chegada reúne tudo o que um condomínio precisa ter em ordem: CNPJ, convenção, regimento interno, ata de eleição do síndico, AVCB, extintores, seguro e o que mais estiver no catálogo da Connect. A equipe trabalha junta no mesmo quadro: cada item tem a sua situação, quem responde por ele e quem trabalha junto, o dia em que a pessoa vai trabalhar nele, o documento e a conversa.

## Onde fica

Escolha o condomínio na barra superior, abra a visão geral em [[Condomínios]] e clique em {{Checklist de chegada}}. No cadastro de um condomínio novo, o checklist é o último passo do guia.

```tela checklist-quadro
rota: /condominios/1/checklist
condominio: residencial-jardim-das-acacias
legenda: Quadro do checklist de chegada
1: .chk-top | Quanto do checklist já está em ordem e a equipe que tem itens
2: .chk-filters | Filtros: pendentes, vencendo, em dia, sem anexo e os seus
3: .chk-group:first-of-type td.chk-status | Situação colorida: clique para trocar
4: .chk-group:first-of-type .chk-myday | Dia no Meu Dia do responsável
5: .chk-group:first-of-type td.chk-doc | Documento anexado ao item
```

## Ler o quadro

Os itens ficam agrupados por categoria (Documentação, Segurança e Bombeiros, Manutenção, Seguros, Financeiro e fiscal, Funcionários). Em cada linha:

- **Responsável**: as iniciais de quem trabalha no item. O primeiro rosto, com anel dourado, é o responsável; os outros são a equipe do item. Passe o mouse para ver o nome.
- **Situação**: a célula inteira fica colorida. Verde é **Em dia**, laranja **Em andamento**, dourado **Vence em breve**, vermelho **Falta providenciar**, **Prazo vencido** ou **Vencido**, e cinza **A verificar** ou **Não se aplica**.
- **Prazo / Meu Dia**: o prazo para regularizar ou a validade do documento e, embaixo, o dia em que o item está no Meu Dia do responsável.
- **Linha do tempo**: quanto falta para o prazo ou para a validade.
- **Documento** e **No app**: o arquivo anexado e se ele aparece para os moradores.

No pé de cada grupo, a barra colorida resume as situações e mostra quantos itens já têm arquivo.

> Use os filtros pequenos no alto: {{Pendentes}}, {{Vencendo ou vencidos}}, {{Em dia}}, {{Sem anexo}} e {{Comigo}} (os itens em que você é o responsável ou está na equipe).

## Trocar a situação com um clique

Clique na célula colorida da situação e escolha a nova: **A verificar**, **Em dia**, **Falta providenciar**, **Em andamento** ou **Não se aplica**.

- **Falta providenciar** e **Em andamento** geram o protocolo do item (CHK-AAAA-NNNNNN) e, sem prazo informado, usam o prazo padrão do catálogo.
- **Em dia** sem validade informada usa a periodicidade de renovação do catálogo. Quando a validade chega perto, o item volta a pedir atenção.

## Abrir a ficha do item

Clique no nome do item. A ficha abre ao lado da tabela, com tudo o que dá para mudar.

```tela checklist-ficha
rota: /condominios/1/checklist
condominio: residencial-jardim-das-acacias
legenda: Ficha do item com documentos e conversa da equipe
antes: clicar main .chk-name a:has-text("CNPJ do condomínio")
recorte: .chk-panel
1: .chk-seg | Situação do item
2: input[name=work_date] | Dia em que o item entra no Meu Dia do responsável
3: .chk-myday-note | Aviso de que o item está no Meu Dia da pessoa
4: #conversa | Conversa da equipe
```

1. Escolha a **situação**.
2. Preencha o **prazo para regularizar**, a **validade do documento** e o **responsável**.
3. Em **Equipe do item**, marque quem mais trabalha junto no item (até 10 pessoas).
4. Em **Fazer em (Meu Dia)**, escolha o dia em que a pessoa vai trabalhar no item.
5. Escreva a **observação**, se precisar, e clique em {{Salvar}}.

## Contas fixas do condomínio

Na categoria **Financeiro e fiscal**, o item **Contas fixas do condomínio** serve para cadastrar logo na chegada as contas que se repetem todo mês. São a água (Copasa), a energia (Cemig), o gás (Gasmig), o telefone e a internet, os salários e as guias de FGTS e INSS.

Abra a ficha do item. Ela mostra:

- **Contas fixas cadastradas**: cada lançamento fixo de despesa do prédio, com o dia do vencimento (dia do mês ou dia útil), como paga e o valor. "Previsto" indica valor que muda todo mês. No fim aparece o total por mês.
- **Falta cadastrar?**: as contas comuns que ainda não aparecem na lista. Clique em uma delas para abrir o cadastro de [[Lançamentos fixos]] já preenchido com a descrição, o dia, como paga e a conta do plano. Os salários já vêm no 5º dia útil e o FGTS e o INSS no dia 20. Confira, informe o valor e salve: você volta para a ficha do item.
- {{Outra conta fixa}}: abre o cadastro em branco para este condomínio.

Depois de cadastradas, as contas aparecem no **Meu Dia**, no dia do vencimento, para o responsável financeiro do condomínio, para quem estiver marcado como **responsável** ou na **equipe** deste item e para todos do Financeiro e do Auxiliar administrativo. O salário no 5º dia útil é contado com os feriados do prédio. Se a conta não tiver baixa até o meio-dia, a administração recebe um aviso. O débito automático aparece no dia para conferir se caiu. Quando todas estiverem cadastradas, marque o item como **Em dia**.

> A lista e os atalhos aparecem para quem pode ver os lançamentos fixos. Cadastrar exige a permissão de alterar lançamentos fixos.

## Meu Dia: ninguém esquece o que tem para fazer

Todo item com responsável ou equipe vira uma tarefa no Meu Dia de cada pessoa (no ERP e no app), às 8h do dia escolhido. Cada um tem a sua tarefa: ninguém precisa avisar o outro.

- Se o item está em **Falta providenciar** ou **Em andamento** e ninguém escolheu o dia, o sistema escolhe sozinho: **3 dias antes do prazo**, nunca antes de hoje.
- Trocar o dia ou o responsável move a tarefa. Tirar o responsável ou o dia cancela a tarefa. Desmarcar alguém da equipe cancela a tarefa daquela pessoa.
- Quando o item fica **Em dia** ou **Não se aplica**, a tarefa de todos é concluída. Se o item for reaberto, ganha uma tarefa nova.
- Se o dia passar sem a tarefa ser concluída, ela aparece em vermelho e é levada para hoje, como as outras tarefas atrasadas do Meu Dia.

>> Tudo sobre [Meu Dia](artigo:meu-dia)

## Anexar o documento (e mandar para o app do morador)

Na ficha do item, em **Documentos**:

1. Escolha o arquivo (PDF, imagem, DOCX, XLSX, ODT ou ODS, até 20 MB).
2. Confira o **nome que aparece** (vem com o nome do item) e a **pasta** em Documentos.
3. Deixe marcado **Mostrar no app do morador** se os moradores podem baixar o arquivo.
4. Clique em {{Anexar e guardar}}.

```tela checklist-documentos
rota: /condominios/1/checklist
condominio: residencial-jardim-das-acacias
legenda: Documentos do item
antes: clicar main .chk-name a:has-text("Convenção registrada")
recorte: #anexos
1: .chk-attachment | Arquivo anexado, com a marca "no app do morador"
2: .chk-upload | Enviar outro arquivo
```

O arquivo vai para o [Disco Virtual](artigo:disco-virtual) do condomínio, na pasta escolhida. Com **Mostrar no app do morador** marcado, ele aparece em **Documentos do prédio** no app, para download. Nenhum e-mail é enviado aos moradores.

- A pasta já vem certa: Documentação e Segurança vão para **Documentos do condomínio**, atas para **Atas**, Manutenção e Seguros para **Contratos**, Financeiro para **Comprovantes** e Funcionários para **Outros**.
- **Mostrar no app do morador** já vem marcado em Documentação, Segurança e Seguros (CNPJ, convenção, regimento, atas, AVCB, apólice). Contratos, financeiro e funcionários vêm desmarcados.
- Para mudar depois, use {{Mostrar no app}} ou {{Tirar do app}} ao lado do arquivo.
- A lixeira ao lado do arquivo tira o anexo do item. O arquivo continua em Documentos.

>! Antes de mostrar um documento aos moradores, confira se ele não tem dado pessoal de alguém (CPF, salário, endereço). Documento de funcionário nunca deve ir para o app.

## Conversa da equipe

No fim da ficha, em **Conversa da equipe**, escreva o que foi feito ou o que falta e clique em {{Enviar}}. Todo mundo que vê o checklist lê e responde. O número ao lado do nome do item, na tabela, mostra quantas mensagens ele tem. A conversa é só da equipe: nunca vai para o morador.

## Nova pendência

Para algo que não está no catálogo (por exemplo, "Portão da garagem sem contrato de manutenção"), clique em {{Nova pendência}} no alto ou em **Adicionar item** no pé de um grupo. Escolha a categoria, escreva o que precisa ser feito e clique em {{Registrar e gerar protocolo}}. O item já nasce como **Falta providenciar**, com protocolo.

## Quem pode fazer o quê

- **Ver o quadro e conversar**: quem tem acesso para ver condomínios.
- **Trocar situação, datas, responsável e equipe**: quem gerencia condomínios.
- **Anexar e mostrar no app**: quem gerencia condomínios e também o Disco Virtual.

Tudo fica registrado no histórico de auditoria: mudança de situação, de responsável e de equipe, anexo, visibilidade no app e mensagem.
