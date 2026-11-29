# 0722 — Barra de abas flutuante que encolhe ao rolar nos apps de celular

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 14:44 (Brasília), com dois prints de outro app como referência de comportamento:
  "quando eu estou [...] empurrando para cima para o conteúdo embaixo aparecer, a barra ela fica pequenininha
  [...] quando eu volto ela para cima ou clico no ícone, ela aumenta de tamanho. [...] Pode replicar dessa forma?"

## Contexto

Os seis apps (Morador, Meu Dia, SAC, Ponto, Portaria, Leituras) já tinham uma barra de abas flutuante de vidro,
mas cada um com uma cópia própria de `src/ui/FloatingTabBar.tsx` que já tinha divergido (marca de aviso só em três,
fundo da aba aberta verde também no Ponto roxo e na Portaria vinho). A sombra ficava na mesma `View` com
`overflow: 'hidden'`, então o iPhone a cortava. A barra não reagia à rolagem.

Do app de referência se copia só o comportamento e o estilo geral (pílula flutuante, vidro, borda clara, fundo
arredondado na aba aberta, ponto vermelho de aviso). Nenhum ícone, marca ou cor dele.

## Decisão

1. **Um componente só**: `src/ui/FloatingTabBar.tsx` e `src/ui/tabBarMotion.ts` iguais byte a byte nos seis apps.
   O que é de cada app (ícones das abas e cores) fica em `src/ui/tabBarConfig.ts`:

   | App | Aba aberta (ícone e nome) | Fundo da aba aberta |
   |---|---|---|
   | Morador | verde `brandStrong` | verde 13% |
   | Meu Dia | azul `brandStrong` | azul 13% |
   | SAC | dourado `accent` | dourado 15% |
   | Ponto | roxo `brand` | roxo 13% |
   | Portaria | vinho `accent` | vinho 12% |
   | Leituras | verde `accent` | verde 13% |

2. **Visual**: pílula de 66 px solta das bordas; vidro (desfoque no iPhone, branco mais denso no Android) com
   brilho no alto e sombra leve embaixo; borda branca por fora e uma segunda borda fraca por dentro; sombra macia
   numa camada de fora, para o iPhone não cortar. O fundo arredondado da aba aberta desliza (spring) até a aba tocada.
3. **Encolher**: o `Screen` do kit, nas telas de aba (`tab`), manda a rolagem para `reportTabScroll`. Rolar 28 px
   para baixo no conteúdo encolhe a barra para 80% e esconde os nomes (só ícones, um pouco maiores e centrados);
   rolar 28 px de volta para cima, chegar perto do topo (32 px), tocar num ícone ou trocar de aba volta ao normal.
   O vaivém elástico do fim da lista no iPhone não conta. Tudo com `useNativeDriver` (transform e opacidade), então
   roda no Expo Go sem biblioteca nova. Com "Reduzir movimento" do aparelho, a troca é um esmaecer curto, sem mola.
4. **Aviso**: `tabBarBadge` número vira um contador vermelho (até 99+) no canto do ícone; `tabBarBadge: '•'` mostra
   só o ponto vermelho. Leituras e Ponto (fila sem internet) passam do dourado para o vermelho. O leitor de tela diz
   o nome da aba e o aviso.
5. `php tools/apps-abas.php` (no job `php` do `quality.yml`) reprova se os dois arquivos comuns ficarem diferentes
   do SAC, se faltar o `tabBarConfig.ts`, se uma aba do `_layout.tsx` não tiver ícone ou se o `Screen` não contar
   a rolagem. Teste de unidade em `apps/sac/__tests__/tabBarMotion.test.ts`.

## Consequências

- Mudar a barra é mudar `FloatingTabBar.tsx` no SAC e copiar para os outros cinco; mudar ícone ou cor é só o
  `tabBarConfig.ts` do app.
- Telas de aba que não usam o `Screen` do kit (nenhuma hoje) não encolhem a barra.
- Sem mudança na API, no banco ou no ERP; não sobe `VERSION_ERP`.
