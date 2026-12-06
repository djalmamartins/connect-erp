---
codigo: AP-111
titulo: Publicar um comunicado
resumo: Publica um comunicado em papel timbrado da Connect para um ou vários condomínios, com anexos, grupos de pessoas e data para sair do app. Ele aparece no app e no portal do morador e, se você marcar, também vai por e-mail.
categoria: comunicacao
rota: /comunicacao/comunicados-gerais
menu: Comunicação > Canais > Comunicados Gerais
icone: list-outline
situacao: funciona
relacionados: agendada, enderecos, assembleia-virtual, votacao, imprimir-e-salvar-em-pdf
palavras: e-mail, descadastrar, comunicados gerais, comunicação, AP-111, anexo, papel timbrado, PDF, grupos, proprietário, inquilino, conselho, vários condomínios, todos os condomínios, etiquetas, tags
manual: sim
rascunho: nao
---

Publica um comunicado para as unidades do condomínio, como aviso de obra, limpeza da caixa d'água da Copasa ou regra nova. O comunicado aparece no app e no portal do morador, com aviso no sininho. Por e-mail ele só vai quando você marca **Também enviar por e-mail**: no dia a dia, a caixa do morador recebe só boleto, atraso, prestação de contas, convite e senha.

## Onde fica

No menu lateral, abra [[Comunicação > Canais > Comunicados Gerais]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela comunicados-gerais
rota: /comunicacao/comunicados-gerais
condominio: residencial-jardim-das-acacias
legenda: Tela Comunicados Gerais
1: menu | Comunicados Gerais no menu lateral
2: main form:not([method=get]) | Novo comunicado
```

## Novo comunicado

1. Preencha o **Título** e o **Texto**. O texto usa o [editor de texto](artigo:editor-de-texto): negrito, listas e links saem iguais no PDF e no app.
2. Em **Anexos**, escolha até 5 arquivos de até 10 MB cada (PDF, imagem, planilha). Eles ficam no [[Documentos > Disco Virtual]] do condomínio, na pasta **Comunicados**.
3. Em **Para quem**, marque os grupos: Proprietário, Inquilino, Morador, Síndico e conselho e Responsável financeiro. Sem nenhum marcado, todos veem.
4. Em **Fica no app até**, escolha a data da remoção automática: no dia seguinte o comunicado some do app e do portal (continua no ERP). Vazio, ele fica.
5. Em **Enviar para**, confira os condomínios (veja abaixo). Com um condomínio só, escolha **Todas as unidades** ou só algumas. Depois, **Agora** ou **Agendar**.
6. Se o comunicado precisa chegar na caixa de e-mail, marque **Também enviar por e-mail**.
7. Clique em {{Salvar e publicar}} e confirme.

```tela comunicados-gerais-form
rota: /comunicacao/comunicados-gerais
condominio: residencial-jardim-das-acacias
legenda: Novo comunicado
recorte: main form:not([method=get])
1: main form:not([method=get]) [name="subject"] | Título (obrigatório)
2: main form:not([method=get]) .me-chrome-top | Texto (obrigatório), com o editor de texto
3: main form:not([method=get]) button:has-text("Salvar e publicar") | Botão {{Salvar e publicar}}
```

### Para quais condomínios

Em **Enviar para**, o botão tem duas posições:

- **Escolher condomínios**: o campo já vem com o condomínio da barra superior. Para somar outro, comece a digitar o nome (por exemplo, "Bela"), escolha na lista com o mouse ou com as setas e o **Enter**, e ele entra como uma etiqueta. Repita para os outros. Para tirar um, clique no **×** da etiqueta ou apague com **Backspace** no campo vazio.
- **Todos os condomínios**: vai para todos os condomínios ativos do seu acesso, sem precisar escolher um por um. O condomínio que ainda não tem unidade ativa fica de fora, e o aviso de publicado diz quais foram.

```tela comunicados-gerais-enviar-para
rota: /comunicacao/comunicados-gerais
condominio: residencial-jardim-das-acacias
legenda: Enviar para, com o campo de etiquetas
recorte: main [data-comm-target]
1: main [data-comm-target] .erp-segmented | Escolher condomínios ou Todos os condomínios
2: main [data-comm-target] .erp-tags__input | Digite o nome e escolha na lista
```

Com dois ou mais condomínios, sai um comunicado em cada um, para todas as unidades, com os mesmos anexos guardados no Disco Virtual de cada condomínio. Se um deles falhar, nenhum é criado. Antes de publicar, o sistema pede confirmação dizendo para quantos condomínios vai.

>! Escolher unidades só dá com um condomínio, o da barra superior. Com vários ou com todos, vai para todas as unidades de cada um.

## Também por e-mail

Com **Também enviar por e-mail** marcado, o comunicado vai para as pessoas da unidade que estão nos grupos escolhidos, têm e-mail e não recusaram comunicado. O texto sai formatado, e os anexos e o PDF ficam no app, com um link no e-mail. No rodapé de cada e-mail vai o link **Não quero mais receber comunicados por e-mail**: a pessoa confirma com um clique, e o cadastro dela fica marcado como "Não quer receber comunicados por e-mail". Boleto, atraso, prestação de contas, convite e senha continuam chegando.

>! A marcação vale na hora de publicar. Editar depois não manda o e-mail de novo.

## Papel timbrado e PDF

{{Ver o PDF}} gera a folha em A4 com o logo e os dados da Connect, a data, o condomínio, o título e o texto, e no fim junta os anexos: cada PDF entra página por página e cada imagem (JPG ou PNG) numa página própria. Planilha e texto aparecem só na lista de anexos da folha. O morador abre o mesmo PDF no app em {{Ver em PDF}}.

> Marque **No PDF, imprimir só os anexos** quando o comunicado é só a capa de um documento (por exemplo, o aviso da Cemig): o PDF sai só com os anexos.

## Editar sem avisar de novo

No detalhe do comunicado, {{Editar}} muda o título, o texto, os anexos, os grupos e a data de saída do app. **Ninguém é avisado de novo.** A data de publicação só muda enquanto o comunicado está agendado. Comunicado cancelado não muda, e aviso de cobrança não se edita aqui. Tirar um anexo não apaga o arquivo: ele continua no Disco Virtual.

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Comunicação**; publicar e editar exigem **erp.announcements.manage**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação, download e PDF fica registrado no histórico (quem fez, quando e o que mudou).

>> Veja também: [Comunicados agendados](artigo:agendada), [Quem recebe os comunicados (endereços)](artigo:enderecos) e [Assembleia virtual](artigo:assembleia-virtual).
