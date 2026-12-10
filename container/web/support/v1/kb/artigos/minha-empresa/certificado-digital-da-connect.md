---
codigo: CN-030
titulo: Enviar o certificado digital A1 da Connect
resumo: Envie o e-CNPJ A1 da Connect, que assina as notas fiscais dos honorários. Veja a validade e troque ou remova o certificado.
categoria: minha-empresa
rota: /minha-empresa/certificado-digital
menu: Minha empresa > Certificado digital
icone: lock-closed-outline
situacao: funciona
relacionados: nota-fiscal-da-connect, dados-fiscais-da-connect
palavras: certificado digital, A1, e-CNPJ, pfx, p12, validade, nota fiscal, minha empresa, CN-030
rascunho: nao
---

Envie o e-CNPJ A1 da Connect, que assina as notas fiscais dos honorários. Veja a validade e troque ou remova o certificado.

## Onde fica

No menu lateral, abra [[Minha empresa > Certificado digital]]. A tela mostra o titular, o CNPJ e até quando o certificado vale. Faltando 30 dias ou menos, o aviso fica amarelo; vencido, fica vermelho.

```tela minha-empresa-certificado
rota: /minha-empresa/certificado-digital
legenda: Certificado digital da Connect
recorte: main
1: menu | Minha empresa > Certificado digital no menu lateral
2: main [name="certificate"] | Arquivo do certificado (.pfx ou .p12)
3: main [name="password"] | Senha do certificado
```

## Como enviar ou trocar o certificado

1. Em **Arquivo do certificado**, escolha o arquivo .pfx ou .p12 do e-CNPJ A1 da Connect.
2. Digite a **Senha do certificado**.
3. Clique em {{Enviar certificado}} (ou {{Trocar certificado}}, se já houver um).

O CNPJ do certificado precisa ser o mesmo da Connect cadastrado em [[Studio > Configurações]].

Para tirar o certificado, clique em {{Remover certificado}} e confirme. As notas param até você enviar outro.

>! Guarde uma cópia do arquivo e a senha com a Connect. O sistema não devolve o certificado.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- O CNPJ do certificado precisa ser o mesmo da Connect cadastrado em Studio › Configurações.
- O certificado e a senha ficam cifrados no cofre do sistema e nunca voltam para a tela nem podem ser baixados.
- Sem certificado, ou com ele vencido, as notas ficam com a situação "Falta dado" até enviar outro.
- Só o Administrador global, com acesso a todos os condomínios, abre estas telas.

## Quem pode usar

Consultar exige **Visualizar Minha empresa**. Enviar, trocar e remover exige **Gerenciar Minha empresa**. As duas são só do Administrador global. Toda ação fica registrada na auditoria.
