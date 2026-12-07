---
codigo:
titulo: App Leituras no celular (iPhone e Android)
resumo: O app Connect Leituras faz as leituras mensais de água, gás e energia pelo celular. Ele acha o prédio pela localização, fotografa o relógio, lê os números na foto e manda a leitura direto para a tela Leituras do ERP, com a foto.
categoria: operacional
rota: /operacional/leituras
menu: Leituras > Leituras
icone: speedometer-outline
situacao: guia
relacionados: leituras, relogios, tarifas, importacao-de-leituras
palavras: app, aplicativo, celular, iphone, android, leitura, hidrômetro, relógio, medidor, água, gás, energia, foto, câmera, localização, consumo
manual: sim
rascunho: nao
---

O **Connect Leituras** é o aplicativo de celular da equipe para fazer as leituras mensais dos relógios de **água**, **gás** e **energia**. A leitura cai direto na tela [[Leituras > Leituras]] do ERP, com a foto do relógio, sem precisar passar a limpo depois.

```tela app-leituras-erp
app: leituras
rota: /
legenda: O app Connect Leituras no celular
```

## Ao abrir o app

O app abre com uma animação curta, igual à dos outros apps da Connect: no verde-claro, com o floral da Connect, a marca da Connect gira e some, entra o **medidor** do ícone e aparece **Leituras**. Leva cerca de 2 segundos e some sozinha. Com **Reduzir movimento** ligado no celular, aparece só o símbolo, sem movimento.

## Como entrar

Use a **mesma conta do ERP** (e-mail ou CPF e senha). Se você usa a verificação em duas etapas no ERP, o app pede o código do autenticador logo depois da senha. Cada pessoa vê só os condomínios vinculados à própria conta. Para gravar leituras, a conta precisa da permissão de lançar leituras; sem ela, o app só mostra.

Depois de entrar, você **continua conectado** neste celular: o app não pede a senha de novo até você tocar em **Sair** ou passar 30 dias sem usar. Logo depois de entrar, o app oferece abrir com **Face ID** (iPhone) ou **digital/rosto** (Android). Ligado, ele pede a biometria ao abrir e ao voltar depois de 5 minutos fora; para ligar ou desligar depois, vá em **Conta**. A biometria fica no celular: o app só recebe "é o dono" ou "não é", e a senha nunca é guardada.

## Achar o prédio pela localização

Ao abrir, o app pega a localização do celular e abre sozinho o prédio onde você está. Ele usa o mesmo ponto do condomínio que a vistoria usa. Se não for o prédio certo, toque em **Trocar** e escolha na lista, que vem do mais perto para o mais longe.

Prédio que ainda não tem localização aparece no fim da lista. Ao chegar nele, escolha o prédio e toque em **Estou aqui: guardar a localização**. Da próxima vez o app abre esse prédio sozinho. O app só guarda o ponto de prédio que ainda não tem; o ponto que já existe não muda por aqui.

> Sem a localização do celular (permissão negada ou sem sinal), escolha o prédio na lista. O resto funciona igual.

## Fazer a leitura

1. No **Início**, veja no anel quantos relógios já foram lidos. Toque em **Continuar leitura** (ou abra a aba **Prédio**).
   A lista mostra cada unidade com um botão por relógio: **Água**, **Gás**, **Energia**. Escolha **Do térreo para cima** ou **Do alto para baixo**, conforme você anda pelo prédio, ou busque pelo número da unidade (ex.: 1001). Toque no relógio que está na sua frente: não há sequência obrigatória (no duplex, leia o gás em cima e a água embaixo, na ordem que quiser).
2. A câmera abre com a unidade e o número do relógio no alto. Ponha o relógio no **quadrado verde**, com os números na **faixa tracejada**. Use o raio para ligar a lanterna em lugar escuro.
3. Segure o celular parado. O app lê os números sozinho e, quando lê o mesmo número duas vezes seguidas, abre a conferência já preenchida, sem precisar tocar no botão. Se demorar, tire a foto pelo botão. Os pretos são a parte inteira e os vermelhos (litros) entram como decimais.
4. Na tela **Conferir a leitura**, confira o número com o relógio. Toque nas caixas para corrigir. Aparecem a leitura anterior e o consumo do mês.
5. Toque em **Confirmar**. A leitura vai para o ERP na hora e o app volta para a lista do prédio, para você escolher o próximo.

> No alto da câmera e da conferência ficam os botões **Água**, **Gás** e **Energia** da mesma unidade. Toque para trocar de relógio sem voltar à lista; o que já foi lido aparece com ✓.

Sem acesso ao relógio (morador viajando, caixa trancada) ou relógio quebrado, toque em **Pular**. O relógio fica marcado como pulado no celular e continua sem leitura no ERP. Para ler depois, toque nele na aba **Prédio**.

> A foto não sai do celular para ser lida. Fica guardada só o **quadrado verde**, pequeno (cerca de 100 KB), e vai para o ERP junto com a leitura, sem os dados de localização da foto.

> Ao digitar a leitura da água ou do gás, a **vírgula entra sozinha** antes dos 3 últimos números: digite todos os números do relógio, pretos e vermelhos, sem vírgula. Na energia não há vírgula automática.

> A leitura automática só existe no app instalado. No Expo Go (versão de teste), tire a foto e digite o número.

>! Confira sempre o número antes de confirmar. A leitura automática ajuda, mas quem responde pela leitura é quem confirma.

## Consumo fora do normal

O app avisa antes de confirmar quando o consumo foge do costume da unidade. Usa as mesmas regras da conferência do ERP: mais que **2 vezes a média** dos meses anteriores, menos que **a metade** da média, ou **consumo zero**. Se o número estiver certo (um vazamento, por exemplo), confirme mesmo assim: a leitura vai marcada e aparece com o aviso na coluna **Situação** da tela Leituras do ERP, para a equipe olhar a foto antes de faturar.

Leitura menor que a anterior é recusada. Confira o número; se o relógio foi trocado, peça para cadastrar o relógio novo em [[Leituras > Relógios]].

## Aba Prédio

Mostra as unidades em quadrados, separadas em **Sem leitura** e **Com leitura**. No alto, escolha **Água**, **Gás** ou **Os dois**, a ordem (**Do térreo** ou **Do alto**) e busque pela unidade ou bloco. A barra mostra quantos já foram lidos. Cor dos quadrados:

- **verde**: leitura já no ERP;
- **azul**: guardada no celular, esperando envio;
- **amarelo**: fora do normal, para olhar;
- **borda vermelha tracejada**: pulado;
- **branco**: falta ler.

Em **Os dois**, cada quadrado mostra a gota (água) e a chama (gás); ao tocar, o app pergunta qual relógio ler. Tocar num relógio já lido abre a leitura para corrigir, enquanto ela não foi cobrada.

## Sem internet

No subsolo ou na casa de máquinas, pode faltar sinal. A leitura conferida fica guardada no celular, com a foto, e vai sozinha quando a conexão voltar. A aba **Enviar** mostra o que ainda está no celular e tem o botão para mandar tudo. Se o ERP não aceitar uma leitura (mês fechado, por exemplo), ela fica lá com o motivo, para corrigir ou apagar.

>! Ao sair da conta, as leituras que ainda não foram enviadas são apagadas do celular. Envie antes de sair.

## No ERP

Em [[Leituras > Leituras]], as leituras do app aparecem como as lançadas na tela, com o link **Foto do app** na coluna do relógio. O consumo, o valor pela tarifa, a trava do mês fechado e o faturamento são os mesmos. Uma leitura já cobrada não muda, nem pelo app.

## Quem pode usar

Quem tem acesso ao ERP e à tela Leituras. Ver as leituras pede a permissão de ver leituras; gravar pede a de lançar leituras. O administrador libera em [[Studio > Usuários]]. Toda leitura gravada pelo app entra no histórico (quem fez, quando, o número lido na foto e se havia posição do celular).

>> Veja também: [Lançar as leituras do mês](artigo:leituras), [Cadastrar relógios (medidores)](artigo:relogios) e [Tarifas de consumo](artigo:tarifas).
