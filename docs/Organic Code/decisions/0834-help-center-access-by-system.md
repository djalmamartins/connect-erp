# 0834 — Central de Ajuda por acesso: só morador (app e web), Portaria, Ponto e Site ficam públicos (ERP 1.12.4)

Data: 12/12/2026 · Situação: Aceito · Substitui a regra "tudo aberto" do ADR 0714

## Contexto
Pedido do Djalma (12/12/2026, por voz): o artigo "O que é o Connect Talk" é informação demais para quem está de fora.
ERP, Connect Talk, Studio, SAC, Leituras e Meu Dia só devem aparecer para quem está logado no ERP. Ficam abertos só
os sistemas que o público usa: Portaria, App do morador e Ponto. No app do morador, separar o app do celular (o estilo
de hoje, que ele aprovou) do app web, com as telas da web, e cobrir cada item do menu (ele procurou "boleto Pix").

## Decisão
1. `Source\Services\Help\HelpAccess`: sistemas públicos `morador`, `morador-web`, `portaria`, `ponto` e `site`
   (o Site é a ajuda do próprio site público: proposta, chamado pelo site, certidão e senha). O resto só para quem tem
   `erp.access`. Categoria que não está em `Systems::LIST` cai no ERP e fica fechada (falha fechada).
2. A Central (`/suporte`, host do site) filtra categorias, contagens, populares, busca, artigos relacionados e o
   `sitemap.xml`. Categoria ou artigo fechado, e o `/suporte/tela/{AP-xxx}`, levam a `/suporte?restrito=1`, que explica
   como a equipe entra.
3. O login do ERP fica em `erp.<domínio>` e a Central em `www.`: as sessões não se veem. O ambiente `support` passa a
   usar a troca com código (ADR 0034, `auth: true`, destino só dentro de `/suporte`). `/ambiente/entrar/support/{código}`
   encaminha para `/suporte/entrar/{código}`, que consome o código e grava só o **passe da ajuda** (`help_staff_pass`: id
   e instante), nunca `authUser`: ninguém fica logado no site por isso. O passe é conferido a cada página: conta ativa
   (ADR 0824), `erp.access` e `SessionRevocation` (sair de todos os lugares derruba o passe). No host único (localhost)
   vale o próprio login.
4. Links de ajuda no ERP (menu Suporte, "Sobre esta tela", sugestões do chamado), no Studio e no SAC usam
   `HelpAccess::link()`.
5. Conteúdo: "O que é o Connect Talk" sai. App do morador (celular) com um artigo por item do menu (Comunicados,
   Documentos, Assembleia digital, Chamado, Ocorrência, Consultar chamados, Autorizar entrada, Correspondências,
   Veículos, Pets, Trocar de unidade, Verificação em duas etapas). Categoria nova **App do morador web** com 17
   artigos e prints da web (opção `sessao: morador` no `shots.mjs`). Sistema **E-mail** separado (só equipe).

## Consequências
- Testes: `EnvironmentsTest::testSupportGoesToTheHelpCenterOnTheSite` (troca com código e destino em /suporte) e
  `testHelpCenterPublicAreasAreOnlyResidentAppsGatehouseTimeClockAndSite`.
- Quem tinha o link de um artigo do ERP salvo e abre sem estar no ERP cai na página inicial com o aviso.
- Ao publicar, `php tools/help.php sync` cria a categoria `app-morador-web` e retira os artigos apagados ou renomeados.
