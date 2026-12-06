# 0766 — Grupo "Agenda" do menu do ERP passa a se chamar "SAC"

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.27
- Relacionadas: 0398 (menu Agenda/Portaria/Leituras), 0631 (SAC e o balão), 0660 (app do SAC)

## Contexto

Em 06/12 o Djalma pediu (por voz) que o grupo do menu lateral do ERP chamado **Agenda**, onde ficam Atendimento
(Chamados, Ocorrências, Manutenções, Vistorias), Equipe, Áreas comuns, Mudanças e Contratos e seguros, passe a se
chamar **SAC**. Na mesma frase disse que "o símbolo deveria ser a agenda".

CONFIRMADO (código): o menu novo é montado em `ErpNav::NEW_GROUPS`; não existe outro item "SAC" no menu lateral do
ERP (o SAC é um sistema à parte, no alternador Ambientes Connect). Então não há nome nem ícone para trocar entre dois
itens.

INFERIDO: a leitura adotada é renomear o grupo para SAC e manter o ícone de agenda (calendário).

## Decisão

1. `ErpNav::NEW_GROUPS`: rótulo `Agenda` → `SAC`; a chave interna `agenda` e o ícone `calendar` ficam, para não
   mudar endereço, cookie nem preferência de ninguém. O menu antigo ("atual", com Operacional) não muda.
2. Central de Ajuda, resumos das telas, guias, textos do chamado de vistoria e README do app Ponto: os caminhos
   `Agenda > ...` viram `SAC > ...`.
3. A seção "Agenda" do Meu Dia e do Dashboard (lista de compromissos) continua com esse nome: é outra coisa.

## Consequências

- Nenhuma rota muda; links antigos continuam abrindo.
- ADRs anteriores (0398, 0697) ficam como histórico com o nome antigo.
