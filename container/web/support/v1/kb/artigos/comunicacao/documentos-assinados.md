---
codigo: CN-032
titulo: Documentos assinados
resumo: Gera a ata e o edital da assembleia, a certidão de débitos e a declaração de quitação do inquilino em PDF já assinados com o certificado digital da Connect e do condomínio, e manda o link para a mesa ou o síndico assinarem pelo gov.br ou com o próprio certificado. Só o Administrador global.
categoria: comunicacao
rota: /comunicacao/documentos-assinados
menu: Comunicação > Canais > Documentos assinados
icone: ribbon-outline
situacao: funciona
relacionados: assembleia-virtual, certidao-de-debitos, comprovante-de-quitacao, comunicados-gerais, nota-fiscal, nota-fiscal-da-connect
palavras: certidão de débitos assinada, nada consta assinado, CND, declaração do inquilino, assinatura digital, certificado digital, ICP-Brasil, A1, e-CNPJ, gov.br, ata assinada, edital assinado, PAdES, cartório, validar.iti.gov.br, síndico, presidente da mesa, secretário, CN-032
rascunho: nao
---

Gera a **ata** e o **edital** da assembleia, a **certidão de débitos** (nada consta) e a **declaração de quitação do inquilino** em PDF, no papel timbrado, já **assinados com certificado digital**: o da Connect e o do condomínio. Quem mais precisa assinar, como o presidente e o secretário da mesa ou o síndico em nome próprio, recebe um **link** e assina pelo **gov.br** ou com o **próprio certificado**. A tela é só do **Administrador global**.

```tela erp-documentos-assinados
rota: /comunicacao/documentos-assinados
legenda: Documentos assinados
1: menu | Comunicação > Documentos assinados no menu lateral
2: main button:has-text("Gerar e assinar") | Botão {{Gerar e assinar}}: gera o PDF assinado pela Connect e pelo condomínio
```

## Vale na lei?

Sim. A assinatura com certificado digital ICP-Brasil vale como assinatura de próprio punho (MP 2.200-2/2001, art. 10; Lei 14.063/2020). O PDF assinado é o original e pode ser registrado no cartório de títulos e documentos sem reconhecer firma.

O **certificado pessoal do síndico (e-CPF) nunca fica no sistema**: pela lei, a chave é só dele. Por isso o síndico, quando assina em nome próprio, assina pelo link. O certificado do **condomínio** (e-CNPJ), que tem o síndico como responsável, assina pelo condomínio.

> A assinatura pelo gov.br é aceita por muitos cartórios, mas não por todos. Antes de registrar, confirme com o cartório.

## Antes de começar

- O certificado A1 da Connect precisa estar em [[Minha empresa > Nota fiscal da Connect > Certificado digital]].
- O certificado A1 do condomínio precisa estar em [[Condomínios > Nota fiscal]]. É o mesmo da nota fiscal.

Sem um deles, o sistema não gera e diz qual falta.

## Gerar a ata ou o edital assinado

1. Abra [[Comunicação > Canais > Documentos assinados]]. Também dá para chegar pela assembleia: no cartão **Ata** ou **Edital de convocação**, toque em **Assinar digitalmente**.
2. Escolha o **documento** (ata ou edital) e a **assembleia**. A ata só existe depois de encerrar a assembleia.
3. Em **Quem mais assina**, preencha o papel e o nome completo de cada pessoa (como está no certificado dela). Na ata, normalmente o presidente e o secretário da mesa, como manda a convenção. Deixe em branco quem não assina.
4. Toque em **Gerar e assinar**.

O PDF sai assinado pela Connect e pelo condomínio na hora. Se ninguém mais assina, o documento já fica **Assinado por todos**.

## Assinar a certidão de débitos ou a declaração do inquilino

1. Emita a certidão em [[Documentos > Certidão de Débitos]] (ou a declaração do inquilino em **Comprovante de quitação**), como sempre. Quem emite continua sendo a equipe.
2. Abra o documento emitido e toque em **Assinar digitalmente**. O botão aparece só para o Administrador global.
3. Confira o documento e toque em **Gerar e assinar**. O síndico já assina pelo certificado do condomínio; preencha o nome só se ele também for assinar em nome próprio.

A certidão **nunca sai com débito**: na hora de assinar, o sistema confere de novo. Se venceu alguma conta depois da emissão, a assinatura é recusada e mostra o débito.

## Mandar o link para quem falta

Depois de gerar, a tela mostra **um link para cada pessoa**, com o botão **Mandar pelo WhatsApp**. O link aparece só nessa hora e vale por 30 dias. Perdeu? Na lista, toque em **Link novo** ao lado do nome: o link antigo deixa de valer.

A pessoa abre o link, baixa o PDF, assina **sem editar** pelo gov.br (assinador.iti.br) ou com o certificado dela e envia o arquivo de volta. O sistema confere se é o mesmo PDF, sem mudança, e se a assinatura vale. Se o nome do certificado não bater com o nome digitado, a lista mostra **Confira**.

## Conferir e guardar

- **Ver o PDF assinado** abre a versão mais nova. Cada assinatura cria uma versão nova; nenhuma é apagada.
- Para conferir as assinaturas, abra o PDF no leitor (painel de assinaturas) ou envie em validar.iti.gov.br.
- Depois de assinado por todos, guarde a ata em [[Documentos > Disco Virtual]], na pasta Atas.
- **Cancelar** (com o motivo) derruba os links que faltavam. As versões já assinadas continuam guardadas.

## Quem pode

Só o **Administrador global**. Para os outros papéis, a tela não aparece no menu e o PDF da ata com as linhas de assinatura também não sai: é a Connect que gera e imprime, já assinado.
