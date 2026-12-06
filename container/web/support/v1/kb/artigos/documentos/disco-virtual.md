---
codigo: AP-122
titulo: Disco Virtual: arquivos do condomínio e quem vê no app
resumo: Guarde os arquivos do condomínio por pasta (atas, contratos, plantas, prestação de contas, documentos do condomínio, comunicados e outros) e escolha quem vê cada um no app do morador: síndico, conselho, proprietários, inquilinos ou todos os moradores.
categoria: documentos
rota: /documentos/disco-virtual
menu: Documentos > Disco Virtual
icone: list-outline
situacao: funciona
relacionados: aplicativo-do-morador, sindico-e-conselho, certidao-de-debitos, declaracao-de-inadimplencia, comprovante-de-quitacao, avisos-de-recebimento
palavras: disco virtual, documentos, quem vê, síndico, conselho, proprietário, inquilino, orçamento, prestação de contas, AP-122
rascunho: nao
---

Guarde os arquivos do condomínio organizados por pasta e escolha, arquivo por arquivo, quem pode ver cada um no app do morador. Os arquivos ficam guardados fora do site e só baixa quem tem acesso ao condomínio.

## Onde fica

No menu lateral, abra [[Documentos > Disco Virtual]]. A tela segue o condomínio escolhido na barra superior: com o **Residencial Belas Artes** escolhido, aparecem só os arquivos dele. Em **Todos os condomínios**, aparecem os de todos, e cada arquivo mostra o nome do condomínio.

```tela disco-virtual
rota: /documentos/disco-virtual
condominio: residencial-jardim-das-acacias
legenda: Tela Disco Virtual
1: menu | Disco Virtual no menu lateral
2: main [data-disk-upload-open] | Botão {{Enviar arquivo}}
3: main .erp-disk-folders | Pastas com quantos arquivos têm e o tamanho
4: main .erp-disk-table thead th:has-text("Quem vê no app") | Quem vê cada arquivo no app
5: main .erp-disk-table .erp-table__actions >> nth=0 | Ações: baixar, quem vê e excluir
```

## As pastas

Os cartões do alto mostram cada pasta com a quantidade de arquivos e o espaço ocupado. Clique numa pasta para ver só os arquivos dela, ou em **Todos**.

- **Atas**, **Contratos**, **Plantas**, **Documentos do condomínio**, **Comunicados** e **Outros**.
- **Prestação de contas**: reúne também as notas fiscais e os comprovantes anexados aos lançamentos. Por isso não há pastas separadas para notas e comprovantes.

## Enviar arquivo

PDF, imagem (JPG, PNG, WebP), DOCX, XLSX, ODT, ODS, CSV, TXT ou XML, até 20 MB.

1. Clique em {{Enviar arquivo}}. Abre uma janela.
2. Escolha a **Pasta** e o **Arquivo**. Para procurar no computador, clique na área tracejada ou em {{Escolher arquivo}}. Se preferir, arraste o arquivo até ela. O envio mostra a barra de progresso e, se falhar, o botão de tentar de novo.
3. Em **Quem vê no app do morador**, ligue as chavinhas de quem pode ver.
4. Clique em {{Enviar}}.

```tela disco-virtual-form
rota: /documentos/disco-virtual
condominio: residencial-jardim-das-acacias
legenda: Janela Enviar arquivo
antes: clicar main [data-disk-upload-open]
recorte: dialog[open]
1: dialog[open] [name="folder"] | Pasta (obrigatório)
2: dialog[open] .cx-upload__zone | Arquivo: clique para procurar no computador ou arraste (obrigatório)
3: dialog[open] [name="title"] | Título (opcional)
4: dialog[open] .erp-disk-audience | Quem vê no app do morador
5: dialog[open] button:has-text("Enviar") | Botão {{Enviar}}
```

### O que preencher

- **Pasta** (obrigatório): Atas, Contratos, Plantas, Prestação de contas, Documentos do condomínio, Comunicados ou Outros.
- **Arquivo** (obrigatório): veja [como funciona o envio](artigo:enviar-arquivos-e-escolher-datas).
- **Título** (opcional): vazio = nome do arquivo.
- **Quem vê no app do morador**: veja a seção abaixo. Sem nenhuma chavinha ligada, só a equipe da Connect vê.

## Quem vê no app do morador

Cada arquivo pode aparecer em **Documentos** no app do morador para um público diferente:

| Chavinha | Quem vê |
|---|---|
| **Todos os moradores** | Todo mundo com cadastro na unidade. Liga essa e as outras ficam desligadas, porque ela já vale por todas. |
| **Síndico** | O síndico e o subsíndico do cadastro [[Cadastros > Síndico e conselho]], com mandato em dia. |
| **Conselho** | Os conselheiros fiscais, consultivos e suplentes do mesmo cadastro, com mandato em dia. |
| **Proprietários** | Quem está cadastrado como proprietário da unidade. |
| **Inquilinos** | Quem está cadastrado como inquilino da unidade. |

Exemplo: um orçamento de pintura da fachada pode ir para **Síndico**, **Conselho** e **Proprietários**, sem aparecer para os inquilinos.

A coluna **Quem vê no app** da lista mostra as etiquetas de cada arquivo; **Só a equipe** quer dizer que nenhum morador vê. Para mudar, clique no ícone do olho na linha do arquivo, ligue ou desligue as chavinhas e clique em {{Salvar}}.

```tela disco-virtual-quem-ve
rota: /documentos/disco-virtual
condominio: residencial-jardim-das-acacias
legenda: Janela Quem vê no app
antes: clicar main [data-disk-audience] >> nth=0
recorte: dialog[open]
1: dialog[open] .erp-disk-audience | Chavinhas de quem vê
2: dialog[open] button:has-text("Salvar") | Botão {{Salvar}}
```

A função **Documentos** precisa estar ligada em [[Configurações > Acesso > Permissões de Moradores]].

>! Antes de liberar, confira se o arquivo pode ser lido pelo público escolhido. Não libere documentos com dados pessoais de outros moradores.

>> Tudo sobre o [Aplicativo do morador](artigo:aplicativo-do-morador) e o cadastro de [Síndico e conselho](artigo:sindico-e-conselho)

## Baixar e excluir

As ações da lista são ícones. Ao passar o mouse, aparece o nome de cada um: **Baixar**, **Quem vê no app** e **Excluir**. Excluir tira o arquivo do Disco Virtual e do app, e a exclusão fica registrada.

## Pesquisar

Use **Buscar por título ou nome** no alto da lista e clique em {{Buscar}}. Para voltar à lista completa, limpe a busca.

> Cada arquivo enviado passa pelo antivírus quando ele está ligado. Arquivo bloqueado não pode ser baixado.

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Documentos**. Enviar, mudar quem vê e excluir pedem a permissão de gerenciar documentos. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Emitir a certidão de débitos](artigo:certidao-de-debitos), [Emitir a declaração de inadimplência](artigo:declaracao-de-inadimplencia) e [Emitir o comprovante de quitação](artigo:comprovante-de-quitacao).
