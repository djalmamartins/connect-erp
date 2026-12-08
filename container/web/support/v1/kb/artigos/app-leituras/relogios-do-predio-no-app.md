---
codigo:
titulo: Escolher a unidade e o relógio no prédio
resumo: Como usar a aba Prédio do app Connect Leituras para escolher a unidade e o relógio (água, gás ou energia) na ordem em que você anda pelo prédio, ver o que falta e o que olhar, e corrigir uma leitura.
categoria: app-leituras
rota:
menu: App de leituras > Prédio
icone: business-outline
situacao: guia
relacionados: fazer-as-leituras-do-mes-no-celular, enviar-as-leituras-guardadas
palavras: relógios, prédio, unidade, escolher, subir, descer, duplex, faltam, para olhar, acima da média, corrigir leitura, cobrada, gás, água
rascunho: nao
---

```tela app-leituras-predio
app: leituras
rota: /predios
legenda: Aba Prédio
1: text="Os dois" | Água, Gás ou os dois juntos, com quanto já foi lido em cada
2: [aria-label^="Ordem"] | Ordem: do térreo para cima ou do alto para baixo
3: text=/^Faltam \d+ unidades?$/ | Unidades que faltam, em quadrados
4: text=/^Lidas \(\d+\)$/ | Unidades já lidas
```

## Passo a passo

1. Toque na aba **Prédio** (ou em {{Continuar leitura}} no Início).
2. No alto, escolha **Água**, **Gás** ou **Os dois**. Embaixo de cada um aparece quanto já foi lido (por exemplo, 6/16).
3. Toque na seta ao lado da busca para trocar de **do térreo para cima** para **do alto para baixo** (1001 primeiro) quando for descer a escada. Ou busque pela unidade ou pelo bloco.
4. As unidades aparecem em quadrados, separadas em **Faltam** e **Lidas** (toque no título para abrir ou fechar). Toque na unidade em que você está:
   - em **Água** ou **Gás**, abre a câmera daquele relógio;
   - em **Os dois**, cada quadrado mostra a gota (água) e a chama (gás), cheias com ✓ quando já lidas; ao tocar, abre embaixo um cartão para cada relógio, com o lugar e a leitura anterior, e {{Ler}}. Embaixo fica **Pular esta unidade (sem acesso)**. Bom para duplex e gás em outro andar.
5. Depois de **Confirmar e voltar à lista**, o app volta para esta lista. Não há ordem obrigatória.

Cores dos quadrados: branco falta; verde lido; azul esperando envio; amarelo consumo para olhar; borda vermelha tracejada pulado. Toque num quadrado já lido para corrigir.

>! Leitura que já virou cobrança no ERP **não muda mais**. Se estiver errada, fale com o financeiro.
