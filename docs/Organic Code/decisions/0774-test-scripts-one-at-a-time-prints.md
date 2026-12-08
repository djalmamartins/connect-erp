# ADR 0774 — Prints da Central de Ajuda na mesma trava dos testes, servidor religado e base fictícia completa

- Situação: Aceito
- Data: 06/12/2026
- Pedido: Djalma (06/12/2026) rodou `bash tools/testar-main.sh` e `bash tools/help/prints.sh` na main 1b0615c4. A integração parou no teste 636 de 786 com "container ... is not running", o smoke e as migrations não rodaram, e nos prints o servidor da porta 8089 caiu no meio (80 prints com ERR_CONNECTION_REFUSED).

## Diagnóstico

- O código estava certo: a integração inteira passou num MariaDB limpo (786 testes, 1 pulado) e as telas que deram "conexão recusada" abrem normalmente.
- Os dois scripts rodaram ao mesmo tempo (o `telas.json` dos prints foi gravado no mesmo minuto em que a integração parou). O `docker compose up -d --wait legacy-db app` do prints.sh mexe no container app em que o testar-main.sh está rodando a suíte. A trava de testes (`tools/trava-testes.sh`, 16/11) só valia para testar-main.sh e lab-atualizar.sh.
- Três marcações e cinco prints faltando eram da base fictícia ou do texto do artigo: o botão "Abrir ficha" virou "Ver" em Usuários do Sistema; o seletor de condomínio da barra superior não é mais um `select` visível; o "Ficou para trás" do Meu Dia e o relatório "Avisos de atraso enviados" dependiam de dados que a base fictícia não tinha.

## Decisão

- `tools/help/prints.sh` pega a mesma trava (`trava_pegar "prints.sh"`): com outro script rodando, ele para e explica. Solta a trava e para o servidor ao sair.
- O log do servidor dos prints fica em `.local/help/servidor-prints.log` (pasta do projeto, sobrevive ao reinício do container). O `shots.mjs` anota em `HELP_RETRY_FILE` os prints que deram ERR_CONNECTION_REFUSED; o prints.sh mostra o fim do log, religa o servidor e tira só esses de novo, uma vez.
- `testar-main.sh`: quando o log da suíte mostra o container app parado, o resumo diz isso ("o código não chegou a falhar") em vez de sair em branco.
- `tools/help/demo-seed.php`: uma tarefa atrasada da conta de demonstração (Meu Dia com "Ficou para trás" em qualquer dia) e os avisos de atraso dos boletos fictícios atrasados nos marcos 10/15/30/45/60 (só o registro em `erp_resident_charge_notices`, nada vai para fila).
- Artigos: Usuários do Sistema (botão {{Ver}}, foto da pessoa) e Como o sistema funciona (`.erp-condo-switch`). Prints novos: ficha de usuários, quatro relatórios que faltavam, Meu Dia e Visão geral.

## Consequências

- Não dá mais para rodar testar-main.sh e prints.sh juntos: rode um, depois o outro.
- Sem tabela nova; migration só registra a versão (ERP 1.9.39).
