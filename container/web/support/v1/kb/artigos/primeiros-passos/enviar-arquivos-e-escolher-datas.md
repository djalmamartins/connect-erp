---
codigo:
titulo: Enviar arquivos e escolher datas e períodos
resumo: Como funcionam o envio de arquivos (clicar para procurar no computador ou arrastar e soltar, um por um, com barra de progresso e "Tentar de novo") e o calendário para escolher uma data ou um período de dois meses, que são iguais em todo o sistema.
categoria: primeiros-passos
rota: /documentos/disco-virtual
menu:
icone: cloud-upload-outline
situacao: guia
relacionados: como-o-sistema-funciona, encontrar-uma-tela, disco-virtual, extrato-conta
palavras: upload, anexo, anexar, procurar, finder, explorer, escolher arquivo, arrastar, soltar, arquivo, enviar, progresso, falha, tentar de novo, data, calendário, período, de, até, intervalo, filtro, agenda
rascunho: nao
manual: sim
---

Em todas as telas do sistema (ERP, Studio, Help Desk, aplicativo do morador e Central de Suporte), o envio de arquivos e a escolha de datas funcionam do mesmo jeito. Aprendeu numa tela, sabe usar em todas.

```tela erp-envio-de-arquivos
rota: /documentos/disco-virtual
condominio: residencial-jardim-das-acacias
legenda: Área de envio de arquivos
1: menu | Documentos > Disco Virtual no menu lateral
2: main :is(a,button,label):has-text("Escolher arquivo") >> nth=0 | Clique ou arraste o arquivo
```

## Enviar arquivos

O campo de arquivo é uma área tracejada com o botão {{Escolher arquivo}} (ou {{Escolher arquivos}}, quando dá para mandar mais de um).

1. Clique em qualquer ponto da área tracejada ou no botão. Abre a janela de arquivos do computador (o **Finder**, no Mac, ou o **Explorador de Arquivos**, no Windows): procure o arquivo e clique em **Abrir**. Se preferir, arraste os arquivos para dentro da área tracejada.
2. Cada arquivo aparece num cartão, com o nome, o tamanho e a miniatura (nas imagens).
3. Errou? Clique no **X** do cartão para tirar o arquivo antes de enviar.
4. Ao enviar, cada cartão mostra a barra de progresso e a porcentagem. Os arquivos sobem **um por um**, na ordem da lista.
5. Quando termina, o cartão mostra **Enviado**.

> Pelo teclado: aperte **Tab** até chegar no botão {{Escolher arquivo}} e depois **Enter** ou **Espaço**; abre a mesma janela.

> Embaixo do botão fica o **tamanho máximo** de cada arquivo e os tipos aceitos. Um arquivo maior ou de tipo não aceito aparece em vermelho na lista e não é enviado; os outros seguem normalmente.

### Quando o envio falha

Se a internet cair ou o servidor recusar, o cartão mostra **Falha no envio** em vermelho e o botão de **Tentar de novo** (as setas em círculo). Clique nele para mandar outra vez. Os arquivos que já foram enviados não são mandados de novo.

>! O sistema não usa as janelas de aviso do navegador. Todo aviso aparece no próprio cartão do arquivo ou no canto da tela.

## Escolher uma data

Os campos de data mostram a data no formato **dd/mm/aaaa**. Você pode:

- digitar a data (as barras entram sozinhas: digite `25122026` e vira `25/12/2026`);
- ou clicar no ícone do calendário e escolher o dia.

O **X** ao lado limpa a data (quando ela não é obrigatória). Se a data estiver fora do permitido (por exemplo, um vencimento antes de hoje), o campo avisa logo abaixo.

## Escolher um período (De / Até)

Nos filtros com **De** e **Até** (extratos, relatórios, listas) e na agenda (início e fim do evento), o calendário abre com **dois meses lado a lado**:

1. Clique no dia inicial. Ele fica destacado.
2. Passe o mouse: os dias do meio ficam marcados até onde o mouse está.
3. Clique no dia final. O período fica marcado e os dois campos são preenchidos.

Embaixo de cada mês aparece a data escolhida (início e fim). Os atalhos {{Este mês}}, {{Mês passado}} e {{Últimos 30 dias}} preenchem o período de uma vez, e {{Limpar}} apaga as duas datas.

> Se você escolher o dia final antes do inicial, o sistema inverte sozinho. No celular, o calendário mostra um mês por vez.

## Pelo teclado

- **Tab** chega ao botão do calendário; **Enter** abre.
- **Setas** andam pelos dias; **Page Up** e **Page Down** trocam o mês; **Home** e **End** vão ao começo e ao fim da semana.
- **Enter** escolhe o dia e **Esc** fecha sem mudar nada.
- No envio de arquivos, o botão {{Escolher arquivo}}, o **X** e o **Tentar de novo** também funcionam com **Tab** e **Enter**.
