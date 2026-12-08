# ADR 0783 — App Leituras mostra o prédio mesmo sem relógio cadastrado

- Status: Aceito
- Data: 06/12/2026
- Versões: ERP 1.9.52, app Leituras 1.1.1
- Migration: 20261206_2330 (só Studio > Versões)

## Contexto

Djalma testou o app Leituras no Expo Go, ligado ao lab do Mac, e o app não encontrava o prédio.

- CONFIRMADO: `MeterReadingApp::buildings()` (ADR 0695) só devolvia condomínios com pelo menos um relógio ativo
  (`EXISTS ... erp_meters`). Prédio sem relógio sumia da lista, e o Início dizia "Nenhum prédio com relógio
  cadastrado no seu acesso" ou "Nenhum prédio com localização perto daqui".
- CONFIRMADO: nenhum script de dados do lab (`lab-dados-exemplo`, `lab-lafayette`, `lab-rateios`) cadastra relógios,
  então no lab a lista ficava vazia até alguém cadastrar em Operacional › Relógios.
- INFERIDO: é a causa do que o Djalma viu; a mensagem exata na tela não foi confirmada.

## Decisão

- `buildings()` devolve todos os condomínios ativos do escopo (mesmo `CondominiumScope`, nada fora do acesso) com o
  campo novo `meters` (total de relógios ativos). `sortByDistance` põe os sem relógio no fim; dentro de cada grupo
  a ordem continua a do ADR 0695 (mais perto primeiro, sem ponto no fim, pelo nome).
- App: na lista, prédio sem relógio mostra "sem relógio cadastrado"; no Início, escolhido ou achado pela
  localização, mostra o aviso para cadastrar em Operacional › Relógios e puxar para atualizar. O "Estou aqui"
  continua valendo para guardar o ponto.
- `tools/lab-relogios.php`: um relógio de água fictício por unidade nos condomínios do lab sem relógio, pelo mesmo
  cadastro da tela (RegistryService `meters`, com auditoria), com a trava dos dados de exemplo (ADR 0162).
- Central de Ajuda: seção "O app não achou o prédio" no artigo do app Leituras.

## Consequências

- O leiturista vê o prédio e entende o que falta, em vez de "não achou".
- Testes: unitário da ordem (sem relógio no fim, mesmo perto) e integração com prédio sem relógio na lista e rota vazia.
