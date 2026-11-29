---
codigo:
titulo: Colocar a sua foto do perfil
resumo: Como enviar, trocar ou remover a sua foto. Ela aparece no lugar das suas iniciais no ERP, no Studio, no Help Desk, no checklist, nos chamados e nos apps da equipe.
categoria: primeiros-passos
rota: /seguranca
menu:
icone: person-circle-outline
situacao: guia
relacionados: entrar-no-sistema, como-o-sistema-funciona
palavras: foto, perfil, avatar, iniciais, minha conta, meu perfil, imagem, rosto
manual: sim
rascunho: nao
---

Onde hoje aparece o círculo com as suas iniciais (por exemplo **DM** ou **JL**), o sistema mostra a sua foto assim que você coloca uma. Sem foto, continuam as iniciais: a primeira letra do primeiro e do último nome.

```tela erp-foto-do-perfil
rota: /seguranca
legenda: Foto do perfil em Minha conta
recorte: main .erp-profile-photo
1: main .erp-profile-photo [type=file] >> nth=0 | Escolher foto: clique ou arraste a imagem
2: main .erp-profile-photo button[type=submit] | Botão {{Salvar a foto}}
```

## Onde a foto aparece

- No alto do ERP, ao lado do seu nome, e no fim do menu lateral.
- No Studio e no Help Desk, no alto da tela e no menu do usuário.
- No checklist de chegada do condomínio: quadro da equipe, responsável de cada item e conversa.
- Nos chamados: nas respostas que você escreve e como responsável na fila do app do SAC.
- Na tela Conta do app Meu Dia e no Perfil do app do SAC.

> A foto do morador, enviada pelo app do morador, continua visível só para ele.

## Como colocar ou trocar

1. Clique no seu nome no alto do ERP e escolha {{Meu perfil}}. A tela **Minha conta** abre no quadro **Foto do perfil**.
2. Em **Escolher foto**, clique para procurar a imagem no computador (abre o Finder ou o Explorador de Arquivos) ou arraste a imagem até lá. Vale JPG, PNG ou WebP de até 3 MB.
3. Clique em {{Salvar a foto}} (ou {{Trocar a foto}}, se já houver uma).

A foto é recortada em quadrado, reduzida e regravada sem os dados de localização do arquivo. Quem tem acesso ao Studio também pode trocar a foto em Minha conta, no Studio.

## Como remover

Na mesma tela, clique em {{Remover a foto}} e confirme. No lugar dela voltam as suas iniciais.

>! Use uma foto do seu rosto, de frente e com boa luz. Ela aparece para toda a equipe que usa o sistema.
