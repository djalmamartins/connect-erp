# CN-015 — Ponto dos funcionários

Origem: pedido do proprietário em 28/11/2026 ("Preciso de um outro app iOS e Android para ponto de funcionário [...]
que só possa bater no local de trabalho"). Batem ponto os funcionários dos condomínios e a equipe da Connect ("Os
dois"). Começa como **controle interno** (decisão do proprietário no mesmo dia). Não existe no inventário APControle;
é página própria da Connect. Decisão: ADR 0697. Pesquisa e prévias: `/mnt/project-files/app-ponto/`.
Rota: `/erp/operacional/ponto` (menu novo: Agenda > Equipe). App: `apps/ponto` (Connect Ponto).
API: `/api/v1/time-clock/*` (gestor) e `/api/v1/time-clock/app/*` (celular ativado).

## Regras implementadas

| Regra | Situação |
|---|---|
| Funcionário do condomínio (`erp_employees`) bate só no prédio do condomínio dele; o empregador é o condomínio | CONFIRMADO |
| Equipe da Connect bate no escritório da Connect ou em qualquer prédio do escopo dela; o empregador é a Connect | CONFIRMADO ("os dois") / INFERIDO (prédios do escopo) |
| Local de trabalho = ponto do prédio da vistoria (`condominium_geolocations`); escritório cadastrado na tela | CONFIRMADO (reuso) |
| Aceita dentro do raio (30–300 m) mais a precisão do GPS, no máximo 30 m de folga; precisão pior que 100 m = recusa | INFERIDO (pesquisa) |
| Local falso (`mocked` do Android) = recusa | CONFIRMADO (pesquisa recomendada e aprovada) |
| QR code da portaria só a até 300 m do prédio; trocar o QR invalida o impresso | INFERIDO |
| Celular ativado com CPF + código de 6 números (24 h, uso único, hash); um celular por pessoa | CONFIRMADO (recomendação aprovada) |
| Face ID, digital ou senha do celular antes de bater; nada de biometria vai para a Connect | CONFIRMADO |
| Marcação só inclusão: NSR e sha256 encadeado por empregador; ajuste aprovado inclui nova ou desconsidera, o original fica | CONFIRMADO (Portaria 671/2021 como referência) |
| Sem internet: hora do celular, até 7 dias, sem futuro; `client_id` não duplica | INFERIDO |
| Espelho: pares entrada/saída, noite conta no dia em que começou, entrada sem saída em 16 h = dia incompleto | INFERIDO |
| Tentativas recusadas guardadas 90 dias e contadas na lista (7 dias) | INFERIDO |
| Permissões `erp.time_clock.view` e `.manage`; equipe da Connect só com acesso global; fora do escopo = 404 | CONFIRMADO |
| Auditoria: código gerado, celular desligado, ajuste decidido, escritório e QR | CONFIRMADO |
| Código de ativação à vista na linha enquanto vale, cifrado, só com `.manage` (ADR 0721) | CONFIRMADO |
| Gestor ajusta batida no espelho: incluir, corrigir, desconsiderar; motivo obrigatório; até 366 dias; original guardada (ADR 0721) | CONFIRMADO |

## PENDENTE

- REP-P certificado (registro no INPI, assinatura ICP-Brasil, AFD e AEJ): etapa posterior (decisão de 28/11/2026).
- Banco de horas, horas extras, escala 12×36 e integração com a folha.
- Prazo de guarda definitivo das marcações (advogado/DPO).
- Lojas (Apple e Google) e build de produção do app.

## Estados

- Sem banco: tela sem dados com aviso.
- Sem condomínio na barra: "Escolha o condomínio".
- Sem funcionários: "Ninguém para bater ponto".
- Prédio sem ponto no mapa: aviso no card Local de trabalho; o app recusa com `no_place`.
- Só `.view`: vê tudo, sem botões de ativar, desligar, aprovar, trocar QR e salvar escritório, sem o código de ativação e sem o formulário Ajustar batida.
- Código vencido: "Código vencido" na linha; gerar um novo.
