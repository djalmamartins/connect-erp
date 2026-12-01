# 0741 — Seletor de condomínio da barra superior com campo de pesquisa

- **Status:** aceito
- **Data:** 2026-12-01
- **Relacionados:** 0030 (condomínio como contexto global, slug na URL), 0154 ("Selecione o condomínio" em Todos).

## Contexto

O seletor da barra superior do ERP era um `<select>` nativo. Com 50 ou mais condomínios a lista não cabe na tela
e não dá para procurar. O Djalma pediu (01/12) que, ao clicar, abra uma lista com uma barra de pesquisa.

## Decisão

- O `<select>` continua no HTML da navbar (sem JavaScript, o botão **Trocar** envia; o servidor valida o escopo
  em `/contexto/condominio`, sem mudança no back-end nem na API).
- Com JavaScript (`erp.js`), o `<select>` fica escondido e um botão mostra o condomínio atual. O clique abre um
  painel com campo de pesquisa (`role="combobox"`) e a lista (`role="listbox"`), com "Todos os condomínios" no topo.
- A pesquisa filtra enquanto digita, sem diferenciar acento nem maiúscula. Setas, PageUp/PageDown, Enter e Esc
  funcionam; Esc limpa a pesquisa e, vazia, fecha. Escolher envia o formulário como antes.
- A contagem ("12 condomínios no seu acesso", "3 encontrados", "Nenhum condomínio encontrado") é anunciada por
  `role="status"`.
- No celular (≤ 640 px) o painel ocupa a largura da tela, como os outros painéis da navbar.
- Só o ERP tem esse seletor de contexto. Os filtros por condomínio de outras telas (ex.: fila do SAC) são filtros
  de lista e ficaram como estão.

## Consequências

- ERP 1.9.0 (migration `20261201_1100_versions_history_condo_picker`).
- Sem dependência nova de frontend; o smoke de render confere o `<select>` com o escopo como antes.
