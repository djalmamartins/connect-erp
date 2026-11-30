# 0737 — Campos estreitos dos formulários do ERP que crescem quando a grade aperta

- Status: Aceito
- Data: 30/11/2026
- Origem: o Djalma, testando a versão de produção com o manual de teste (Residencial Belas Artes), achou em
  Condomínios > Áreas comuns os horários "um em cima do outro", principalmente no notebook.

## Causa

As definições do cadastro usam `span` 2 e 9 (Abre às/Fecha às das áreas comuns, Das/Até das reservas, Andar da
unidade, Banco/Agência/Carteira da conta bancária, Placa/Entrada/Hora/Saída do registro de acessos, Código do centro
de custo, Turnos, Assunto do aviso de recebimento), mas o `erp.css` só tinha `erp-col-3/4/6/8/12`. Sem a classe, o
campo ficava com 1/12 da linha (cerca de 35 px a 1280 px) e o campo de hora, com 122 px de largura mínima, passava
por cima do vizinho.

## Decisão

1. `erp.css` ganha `erp-col-2`, `erp-col-9` e `erp-col-10`.
2. `.erp-form__grid` vira container (`container-type: inline-size`) e mede a própria largura, que muda com o
   histórico ao lado, o modal ou a tela cheia:
   - até 760 px de grade: `erp-col-2` ocupa meia linha (os dois horários juntos numa linha) e `erp-col-9/10` 8/12;
   - até 480 px de grade: `erp-col-3/4` meia linha e `erp-col-8/9/10` a linha inteira;
   - abaixo de 640 px de tela continua valendo a regra de sempre (um campo por linha).
3. Em monitor grande (grade acima de 760 px) nada muda: os quatro campos de antecedência e horário seguem numa linha.

## Conferência

Playwright na base de demonstração (`tools/help/demo-seed.php`) a 1920, 1366, 1280, 1024, 800 e 390 px, em Áreas
comuns, Reservas, Unidades, Contas bancárias, Registro de acessos, Avisos de recebimento e Centros de custo: nenhum
campo passa da própria caixa nem encosta no vizinho. Teste: `FormFieldStandardTest::testErpNarrowSpansExistAndGrowWhenTheGridIsNarrow`.
