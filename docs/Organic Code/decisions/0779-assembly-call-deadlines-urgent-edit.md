# ADR 0779 — Prazos da convocação de assembleia, convocação de urgência e Editar

- Status: Aceito
- Data: 06/12/2026
- Versões: ERP 1.9.44
- Sobre: ADR 0088 (assembleia), ADR 0211 (conferência), ADR 0735 (edital)

## Contexto

O Djalma, olhando a convocação em Comunicação › Assembleia Virtual (06/12/2026), pediu:

1. Espera da segunda chamada de **15 minutos** quando a assembleia for virtual e **30 minutos** na presencial.
   Antes, o sistema exigia 30 minutos em qualquer formato.
2. Uma **convocação de emergência**, de um dia para o outro ou em 2 dias. Antes, o edital só saía com 8 dias
   de antecedência, fixos no código.
3. Um botão **Editar** na convocação, inclusive ali mesmo quando dá erro ao convocar.

Base legal pesquisada (Código Civil, arts. 1.331 a 1.358-A):

- CONFIRMADO: o Código Civil **não fixa** antecedência do edital nem intervalo entre a primeira e a segunda
  chamada. Quem fixa é a **convenção** (art. 1.334, III: "a forma de sua convocação"). O art. 1.354 exige que
  **todos** os condôminos sejam convocados, senão a assembleia não pode deliberar. O art. 1.353 permite a segunda
  convocação com qualquer número, salvo quórum especial.
- CONFIRMADO: o art. 1.354-A (Lei 14.309/2022) permite a assembleia virtual se a convenção não proibir; o edital
  precisa dizer como acessar, manifestar-se e votar. Também não fixa prazo.
- CONFIRMADO: assembleia extraordinária pode ser convocada pelo síndico ou por 1/4 dos condôminos (art. 1.355).
- INFERIDO: 8 a 10 dias é a praxe das convenções (o "8 dias" vinha da prática da Lei 4.591/64). Muitas convenções
  preveem prazo menor para urgência; sem previsão, a convocação curta corre risco de anulação se algum condômino
  provar que não teve como comparecer. Por isso o sistema não decide pela lei: usa o prazo que a equipe põe no
  cadastro do condomínio, conforme a convenção.

## Decisão

- **Segunda chamada** (`Assemblies::SECOND_CALL_MINUTES`): virtual 15 minutos; presencial e híbrida 30 (na híbrida
  há gente no local). Lido do formato escolhido no formulário e na API.
- **Prazos por condomínio**: colunas `condominiums.assembly_notice_days` (padrão 8) e
  `assembly_urgent_notice_days` (padrão 1, nunca maior que o normal), editadas no cadastro do condomínio, quadro
  **Assembleias**, com o aviso de que vale a convenção. `Assemblies::noticeDays()` é a única regra, usada pelo
  convocar, pela conferência (ADR 0211) e pelas telas.
- **Convocação de urgência**: `erp_assemblies.urgent` + `urgent_reason` (10 a 500 caracteres, obrigatório). Só para
  assembleia **extraordinária**. O motivo sai em destaque no edital ("Convocação de urgência, com prazo reduzido
  conforme a convenção do condomínio, pelo seguinte motivo: ..."), e a conferência mostra um lembrete para checar
  a convenção.
- **Editar** (`POST /api/v1/assemblies/{id}/edit`, `Assemblies::update()`), o mesmo formulário da Nova assembleia
  (`pages/assemblies/form.php`):
  - rascunho: muda tudo, nada é publicado; se o edital tinha sido ajustado à mão, o aviso pede para conferir o texto;
  - convocada: só o título muda sem novo edital. Mudar tipo, formato, local, data/horário, urgência ou pauta exige
    nova convocação de todos (art. 1.354), com o prazo da convenção **contado de hoje**: o edital anterior é
    cancelado ("Substituído pelo edital retificado") e sai um **edital retificado**, que diz o que mudou. Exige
    também `erp.announcements.manage`, como o convocar. Se a publicação falhar, a assembleia volta a rascunho;
  - aberta, encerrada ou cancelada: não muda (a assembleia segue a pauta do edital).
- **Erro ao convocar**: a mensagem aparece no cartão da assembleia com o botão **Editar a assembleia**, que abre o
  formulário já preenchido na primeira convocação.

## Consequências

- Migration `20261206_2010_assembly_urgent_notice` (e o `.down.sql`); condomínios existentes ficam com 8 e 1 dia.
- `MIN_NOTICE_DAYS` continua como padrão e fallback de banco sem a migration.
- Testes: `AssemblyNoticeDeadlinesTest` (unitário: espera por formato, urgência, edital, mudanças, validação dos
  prazos, conferência) e `AssemblyEditUrgentIntegrationTest` (MariaDB: urgência com o prazo do condomínio, editar
  rascunho, convocada com edital retificado, aberta não edita); render-smoke da tela.
- PENDENTE: o texto de cada convenção é responsabilidade da equipe; o sistema não lê a convenção.
