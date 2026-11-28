# 0697 — App Connect Ponto: ponto dos funcionários só no local de trabalho

- Status: Aceito
- Data: 28/11/2026
- Pedido: Djalma, 28/11/2026 13:37 (Brasília): "Preciso de um outro app iOS e Android para ponto de funcionário, faz uma
  busca e pesquisa a melhor forma de fazer que só possa bater no local de trabalho". Pesquisa e prévias em
  `/mnt/project-files/app-ponto/` (PLANO.md). Depois: ícone "uma digital e o fundo dourado" (prévias C roxa e D branca; às 14:21 escolheu a D, "dourado com branco"),
  quem bate é "os dois" (funcionários dos condomínios e equipe da Connect) e **controle interno primeiro**.
- Número: 0696 ficou com o app Portaria (PR #780, migration 20261128_1700), por isso esta é a 0697, a migration
  é a `20261128_1800` e a tela é a CN-015 (CN-014 é a do app da Portaria).

## Decisão

1. **App novo `apps/ponto`** (Expo 58, mesma base dos apps da equipe): Ativar, Ponto, Mês, Comprovantes, Conta, QR e
   Pedir ajuste. Ícone D: digital branca sobre o dourado `#ecd27a→#b8901f` com o floral Connect. Fonte do ícone em
   `/mnt/project-files/app-ponto/fonte/icone.js`.
2. **Quem bate e onde**: funcionário do condomínio (`erp_employees`) só no prédio dele, empregador = condomínio; equipe
   da Connect (conta com `erp.access` nos papéis da equipe) no escritório (`erp_time_clock_offices`) ou em prédio do
   escopo, empregador = Connect. O ponto do prédio é o da vistoria (`condominium_geolocations`), sem cadastro novo.
3. **Só no local de trabalho** (`TimeClockRules::evaluate`, servidor decide): recusa local falso (`mocked`), precisão
   pior que 100 m, local sem ponto e marcação fora do raio (30–300 m) mais folga de até 30 m pela precisão. QR code da
   portaria para GPS fraco dentro do prédio, aceito só até 300 m. Recusa vira tentativa (`erp_time_clock_attempts`,
   90 dias) que o gestor vê na lista.
4. **Celular da pessoa**: o gestor gera um código de 6 números (24 h, uso único, sha256); a pessoa ativa com CPF +
   código; o token de 64 hex fica no cofre do aparelho e o banco guarda só o sha256. Um celular por pessoa: ativar
   outro desliga o anterior. Limite de tentativas pelo `LoginThrottle`. Antes de bater, Face ID, digital ou a senha do
   aparelho (`expo-local-authentication`); nenhuma biometria sai do celular.
5. **Marcações invioláveis**: só inclusão; NSR e hash sha256 encadeado por empregador (`condo:{id}` ou `connect`), com
   `GET_LOCK` para a sequência. `client_id` por celular torna o reenvio seguro; dois toques em 60 s são barrados.
   Sem internet, vale a hora do celular até 7 dias (sem futuro, 2 min de folga). Ajuste pedido no app (incluir ou
   desconsiderar) e decidido no ERP: incluir grava marcação nova (`method = adjustment`); desconsiderar tira das horas.
   O original nunca é apagado. Comprovante com empregador, local, pessoa (CPF mascarado), data e hora, NSR e código.
6. **Espelho**: pares entrada/saída em ordem; turno da noite conta no dia em que começou; entrada sem saída em 16 h =
   dia incompleto; a marcação depois disso abre par novo.
7. **ERP**: tela CN-015 (Agenda > Equipe > Ponto dos funcionários, `/operacional/ponto`), com `?quem=equipe` para a
   equipe da Connect (só acesso global), espelho por `?pessoa=employee:ID&mes=AAAA-MM`, pedidos de ajuste, escritório e
   QR code para imprimir (`?qr=1`). Permissões `erp.time_clock.view` e `.manage` (developer, super_admin e manager).
8. **API** (OpenAPI, tag Ponto): gestor em `/api/v1/time-clock/*` (sessão ou token da equipe) e app em
   `/api/v1/time-clock/app/*` (token do celular, sem sessão nem CSRF). Ponte do lab `PONTE_APP=ponto`
   (`tools/app-ponto/celular.sh`, portas 8094/8085).

## Controle interno, não REP-P

A Portaria MTP 671/2021 só exige REP-P certificado (INPI, ICP-Brasil, AFD/AEJ) para quem usa o programa como registro
eletrônico oficial. Começamos como controle interno; a estrutura (NSR, corrente de hash, comprovante, ajuste sem
apagar) já foi pensada para a certificação numa etapa posterior.

## Consequências

- Seis tabelas novas (migration `20261128_1800`), na lista do `TestCase` e no registro LGPD (linha 20).
- Pendente: REP-P, banco de horas, horas extras e escalas, integração com a folha, prazo de guarda definitivo e build
  nas lojas (contas Apple/Google da Connect).
