---
codigo: AP-005
titulo: Cadastrar proprietários e inquilinos
resumo: Cadastre as pessoas de cada unidade: proprietário, inquilino, morador e responsável financeiro. A mesma pessoa pode estar em várias unidades e em vários condomínios: pesquise antes de cadastrar e só acrescente o vínculo.
categoria: cadastros
rota: /cadastros/proprietarios-e-inquilinos
menu: Cadastros > Proprietários e inquilinos
icone: list-outline
situacao: funciona
relacionados: sindico-e-conselho, funcionarios, fornecedores, advogados
palavras: proprietários e inquilinos, cadastros, AP-005, morador, condômino, proprietário, inquilino, responsável financeiro, cpf, boas-vindas, convite, whatsapp, acesso ao app
rascunho: nao
---

Cadastre as pessoas de cada unidade: proprietário, inquilino, morador e responsável financeiro. A mesma pessoa pode estar em várias unidades e em vários condomínios: pesquise antes de cadastrar e só acrescente o vínculo.

## Onde fica

No menu lateral, abra [[Cadastros > Proprietários e inquilinos]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela proprietarios-e-inquilinos
rota: /cadastros/proprietarios-e-inquilinos
condominio: residencial-jardim-das-acacias
legenda: Tela Proprietários e inquilinos
1: menu | Proprietários e inquilinos no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Nova pessoa") | Botão {{Nova pessoa}}
3: main :is(form[method=get], .erp-filters) | Filtros: Pesquisar, Condomínio, Vínculo e Situação
4: main table thead | Colunas da lista
```

## Como cadastrar

1. Clique em {{Nova pessoa}}, no alto da lista.
2. Preencha os campos obrigatórios: **Condomínio**, **Vínculo**, **Nome completo ou razão social** e **Situação**. Os outros podem ficar para depois.
3. Clique em {{Salvar}}.
4. O registro aparece na lista. Se faltar algo, o campo fica marcado em vermelho com a explicação.

```tela proprietarios-e-inquilinos-nova-pessoa
rota: /cadastros/proprietarios-e-inquilinos/novo
condominio: residencial-jardim-das-acacias
legenda: Formulário: nova pessoa
recorte: main form:not([method=get])
1: main form:not([method=get]) [name="condominium_id"] | Condomínio (obrigatório)
2: main form:not([method=get]) [name="unit_id"] | Unidade
3: main form:not([method=get]) [name="relationship"] | Vínculo (obrigatório)
4: main form:not([method=get]) [name="name"] | Nome completo ou razão social (obrigatório)
5: main form:not([method=get]) [name="status"] | Situação (obrigatório)
6: main form:not([method=get]) button:has-text("Salvar") | Botão {{Salvar}}
```

### O que preencher

- **Condomínio** (obrigatório).
- **Unidade**: Unidade cadastrada em Condomínios › Unidades.
- **Unidade (texto)**: Preenchido pela unidade escolhida; digite só se ela ainda não estiver cadastrada.
- **Vínculo** (obrigatório): Opções: Proprietário, Inquilino, Morador e Responsável financeiro.
- **Nome completo ou razão social** (obrigatório).
- **CPF/CNPJ**: Exemplo: CPF ou CNPJ.
- **E-mail**: Exemplo: nome@exemplo.com.
- **Telefone**.
- **É WhatsApp**: Marque se o telefone é WhatsApp. Com ela marcada, dá para mandar as boas-vindas pelo WhatsApp.
- **Início do vínculo**.
- **Fim do vínculo**.
- **Recebe boleto por e-mail**.
- **Recebe boleto pelo WhatsApp**: só com a autorização da pessoa; exige o telefone com DDD. Veja [Envio dos boletos pelo WhatsApp](artigo:envio-pelo-whatsapp).
- **Não quer receber comunicados por e-mail**.
- **Observações**.
- **Situação** (obrigatório): Opções: Ativo e Inativo.
- **Boas-vindas** (só no cadastro novo): Não enviar agora, Enviar por e-mail ao salvar ou Enviar pelo WhatsApp ao salvar.

## Pesquisar e filtrar

Use os filtros no alto da lista: **Pesquisar**, **Condomínio**, **Vínculo** e **Situação**.
Depois clique em {{Filtrar}}. Para voltar à lista completa, limpe os filtros.

## O que a lista mostra

Colunas: **Nome completo ou razão social**, **Condomínio**, **Unidade (texto)**, **Vínculo**, **Cpf/cnpj**, **Telefone**, **Acesso ao app** e **Situação**.

## Ações de cada linha

- Clique no nome (primeira coluna) para abrir o registro.
- **Boas-vindas** abre a janela para mandar o convite do app por e-mail ou pelo WhatsApp (some quando a pessoa já entrou).
- **Editar** abre o cadastro para alterar. Salve para gravar a mudança, que fica no histórico.

> O responsável financeiro é quem recebe a cobrança. Marque também se a pessoa aceita cobrança e comunicados por e-mail.

> Para ligar uma pessoa já cadastrada a outra unidade, abra o cadastro dela e acrescente o vínculo.

>! CPF, e-mail e telefone são dados pessoais (LGPD): cadastre só o necessário e não envie listas para fora do sistema.

## Enviar boas-vindas

1. Ninguém recebe nada só por estar cadastrado: as boas-vindas saem quando você manda.
2. Na lista, a coluna **Acesso ao app** mostra em que pé está cada pessoa: *Sem acesso*, *Convite enviado*, *Convite vencido* ou *Já entrou*.
3. Clique em {{Boas-vindas}} na linha da pessoa (ou abra a ficha e use o quadro **Boas-vindas**).
4. Escolha {{Enviar por e-mail}} ou {{Abrir no WhatsApp}}. O WhatsApp abre no seu celular ou computador, já na conversa com a pessoa e com o texto pronto: confira e aperte enviar.
5. No cadastro novo, escolha em **Boas-vindas** se quer mandar ao salvar (vem marcado *Não enviar agora*).

> As boas-vindas são o convite para criar a conta no app do morador: o link vale 7 dias e só funciona uma vez. Mandar de novo cancela o anterior.

> Para mandar, a pessoa precisa de **E-mail** (vira o login) e **CPF/CNPJ** no cadastro. Pelo WhatsApp, também do **Telefone** com DDD e da caixa **É WhatsApp** marcada.

>! O texto do WhatsApp leva só o primeiro nome, o condomínio e o link. Não mande CPF, valores ou dados da unidade pela conversa.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- A mesma pessoa pode ter vínculo com várias unidades e condomínios, mas não pode ter o mesmo vínculo duas vezes com a mesma unidade.
- Marcar **Recebe boleto por e-mail** exige um e-mail e faz a pessoa receber o aviso de cobrança. Marcar **Não quer receber comunicados por e-mail** tira a pessoa dos comunicados gerais (a cobrança continua seguindo a opção do boleto).
- O vínculo vale do **Início** ao **Fim do vínculo**. Quando o inquilino sai, preencha o fim ou inative o vínculo, em vez de excluir: o histórico de quem morou ali continua.
- Vínculo com **Fim do vínculo** já passado é gravado como inativo: a pessoa sem unidade sai das listas de ativos.
- O CPF/CNPJ é opcional, mas cada documento é de uma pessoa só: o mesmo CPF pode estar em vários vínculos, sempre com o mesmo nome. Com outro nome, o sistema avisa e não grava.
- As boas-vindas por e-mail são o mesmo convite de Configurações › Criação de usuários para moradores: não é um e-mail a mais para o morador. Pelo WhatsApp, o sistema não manda nada sozinho: só monta a conversa com o texto e o link, e quem clicou envia. Os dois envios ficam registrados no histórico do sistema (quem mandou e quando), sem o link.
- Antes de gravar, o sistema confere os campos obrigatórios e se o condomínio escolhido está no seu acesso. Se algo estiver errado, nada é gravado e o formulário mostra o que corrigir.
- Toda inclusão, alteração e exclusão entra no histórico (quem fez, quando e o que mudou), que você vê no próprio registro.
- Excluir não apaga de verdade: o registro sai das listas, mas continua guardado com o histórico. Por isso, para quem saiu ou deixou de valer, prefira mudar a **Situação** para inativo.

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Cadastros**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Cadastrar síndico e conselho](artigo:sindico-e-conselho), [Cadastrar funcionários do condomínio](artigo:funcionarios) e [Cadastrar fornecedores](artigo:fornecedores).
