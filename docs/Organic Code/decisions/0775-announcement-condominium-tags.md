# 0775 — Escolher condomínios por etiquetas e "Todos os condomínios" no comunicado

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.40
- Relacionadas: 0735 (comunicado em vários condomínios), 0741 (seletor de condomínio com pesquisa), 0687 (sugestão ao digitar)

## Contexto

Em Comunicação › Comunicados Gerais › Novo comunicado, a opção "Enviar para vários condomínios" abria uma grade
de caixas de marcar com todos os condomínios do escopo (17 no lab). O Djalma (06/12/2026) achou trabalhoso sair
clicando e pediu: um botão para enviar a todos sem escolher e, para escolher alguns, um campo onde se digita o nome,
escolhe na lista e o condomínio entra como etiqueta (tag). A prévia foi aprovada como desenhada.

## Decisão

1. **Enviar para** com um botão de duas posições: "Escolher condomínios" (padrão) e "Todos os condomínios (N)".
   Some a caixa "Enviar para vários condomínios". Com um condomínio só no escopo, a tela continua só com o nome.
2. **Campo de etiquetas** (`[data-erp-tags]` em `erp.js`, componente genérico): transforma um `<fieldset>` de caixas
   de marcar num campo com etiquetas e lista filtrada ao digitar (sem acento e sem maiúscula), setas, Enter, Esc,
   × e Backspace; combobox/listbox acessível. As caixas continuam no HTML como fonte da verdade (sem JavaScript
   elas aparecem e funcionam); o componente só marca, desmarca e dispara `change`. Já vem com o condomínio da barra.
3. **Escolher unidades** só aparece quando o único escolhido é o condomínio da barra (as unidades listadas são dele).
4. **Todos os condomínios** manda `all_condominiums: true` para `POST /api/v1/announcements`. O servidor pega todos
   os condomínios ativos do escopo de quem envia (`CondominiumScope::allowedIds`), sem o teto de 50 do
   `condominium_ids`, sempre para todas as unidades, ignorando a lista enviada. Condomínio sem unidade ativa fica de
   fora em vez de barrar o lote e volta em `skipped` (nomes); o aviso da tela mostra quais. Unidades com "todos"
   continuam proibidas (400). O resto do lote é o da ADR 0735: tudo ou nada, mesmo `batch_key`, teto diário por
   condomínio.

## Consequências

- Outras seleções múltiplas de condomínio (acesso da equipe em Configurações › Administração) podem usar o mesmo
  `data-erp-tags` sem mudar o servidor; ficaram como estavam até o Djalma pedir.
- Testes: `AnnouncementLetterheadIntegrationTest::testAllCondominiumsUsesScopeAndSkipsWithoutUnits` e o
  render-smoke do AP-111 com vários condomínios. OpenAPI com `all_condominiums`.
- Central de Ajuda: artigo Comunicados Gerais, seção "Para quais condomínios", com o print
  `comunicados-gerais-enviar-para` gerado no Mac.
