---
codigo: CN-029
titulo: Emitir as notas fiscais do mês para os condomínios
resumo: Gere de uma vez as notas da Connect do mês: veja quais condomínios ainda não têm nota, peça todas as que faltam e envie a fila para a Receita, ou emita uma por uma.
categoria: minha-empresa
rota: /minha-empresa/emitir-notas
menu: Minha empresa > Emitir notas do mês
icone: send-outline
situacao: funciona
relacionados: nota-fiscal-da-connect, certificado-digital-da-connect, dados-fiscais-da-connect, honorarios
palavras: emitir nota, nota do mês, NFS-e, honorários, gerar notas, Emissor Nacional, minha empresa, CN-029
rascunho: nao
---

Gere de uma vez as notas da Connect do mês: veja quais condomínios ainda não têm nota, peça todas as que faltam e envie a fila para a Receita, ou emita uma por uma.

## Onde fica

No menu lateral, abra [[Minha empresa > Emitir notas do mês]]. No alto aparecem quantos contratos estão ativos no mês, quantas notas já foram emitidas, quantas estão na fila e quantos condomínios ainda não têm nota.

```tela minha-empresa-emitir-notas
rota: /minha-empresa/emitir-notas
legenda: Emitir as notas do mês
1: menu | Minha empresa > Emitir notas do mês no menu lateral
2: main form.erp-filters | Competência
3: main table thead | Condomínios ainda sem nota no mês
```

## Como emitir as notas do mês

1. Escolha a **Competência** e clique em {{Ver}}.
2. Clique em {{1. Pedir as que faltam}} e confirme. O sistema cria o pedido de cada condomínio com contrato ativo que ainda não tem nota no mês.
3. Clique em {{2. Enviar as notas da fila}} e confirme. As notas vão para a Receita, até 50 por vez. Se sobrar, clique de novo.
4. Veja o resultado no aviso do alto e, para cada nota, em [[Minha empresa > Nota fiscal]].

Para emitir só um condomínio, clique em {{Emitir}} na linha dele.

> Com **Emitir sozinha todo mês** ligado em [[Minha empresa > Dados fiscais]], o sistema faz os dois passos sozinho no dia escolhido.

O condomínio precisa ter CNPJ cadastrado. Na lista, o condomínio sem CNPJ aparece marcado.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- Só entram os condomínios com contrato de honorários ativo no mês. Cada contrato tem no máximo um pedido aberto por mês, então clicar duas vezes não repete a nota.
- Enviar a fila manda até 50 notas por vez. Se sobrar, clique de novo.
- Com "Emitir sozinha todo mês" ligado em Dados fiscais, o sistema faz os dois passos sozinho no dia escolhido.
- Com as notas fiscais desligadas em Studio › Configurações › Modo de teste, nenhuma nota é pedida nem enviada. Em teste, as notas vão para a produção restrita da Receita e não têm valor fiscal.
- Só o Administrador global, com acesso a todos os condomínios, abre estas telas.

## Quem pode usar

Consultar exige **Visualizar Minha empresa**. Pedir e emitir exige **Gerenciar Minha empresa**. As duas são só do Administrador global. Toda ação fica registrada na auditoria.
