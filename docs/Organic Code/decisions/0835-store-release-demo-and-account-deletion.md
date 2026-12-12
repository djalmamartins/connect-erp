# 0835 — Apps nas lojas: conta de demonstração para a revisão, "Excluir minha conta" e build pelo EAS (ERP 1.12.5)

Data: 12/12/2026 · Situação: Aceito

## Contexto
O Djalma abriu as contas de desenvolvedor da Apple e do Google (12/12/2026) e pediu para preparar os apps para a primeira versão nas lojas. Três exigências das lojas ainda faltavam:
1. A revisão da Apple (regra 2.1) e o "Acesso ao app" do Google Play pedem um **login nosso** com dados realistas. Não é um "usuário da Apple".
2. App com conta precisa permitir **excluir a conta dentro do app** (App Store 5.1.1(v)) e por uma **página na web** (Google Play, política de exclusão de conta). O app do morador só tinha o pedido LGPD em texto livre (ADR 0604).
3. Nenhum app tinha `eas.json`; a versão era 0.1.0 e a URL do servidor era a do laboratório.

Decisão do Djalma no cartão (12/12): **só o app do Morador vai para a loja aberta** nesta versão; os 5 apps da equipe (Meu Dia, SAC, Leituras, Ponto, Portaria) vão pelo TestFlight e pelo teste interno do Google, sem revisão.

## Decisão
1. **Condomínio de demonstração na produção** (`Source\Services\Erp\StoreReviewDemo`, `tools/lojas/conta-revisao.php`): "Residencial Belas Artes", Belo Horizonte-MG, razão social marcada "(demonstração para as lojas de aplicativos)", 6 apartamentos (101 a 302) com donos fictícios sem CPF, e-mail ou telefone, todas as funções do portal ligadas, salão de festas e churrasqueira, três taxas do 101 (duas pagas, a do mês em aberto, sem boleto registrado em banco), comunicados, encomendas, pet e regulamento (`ResidentLabExamples`). Sem CNPJ, sem contrato de administração (a NFS-e mensal da Connect não pega) e sem banco ligado.
   - Conta do revisor: `revisao.lojas@connectcondominios.com.br`, papel Morador, ligada ao 101. Cada execução dá uma senha nova e derruba os celulares antigos. Recusa um e-mail que já é de conta real (equipe ou morador de outro condomínio).
   - `--recriar` apaga e cria de novo antes de cada envio; `--remover` apaga. Só apaga o condomínio com o nome **e** a razão social da demonstração. A rotina de apagar virou `CondominiumPurge`, a mesma do Lafayette.
   - Isolamento: o morador só vê a própria unidade e o vínculo é só com o condomínio de demonstração. Quem não é Admin global não vê o condomínio, a não ser que alguém o ligue à pessoa.
2. **Excluir minha conta** (`Source\Services\Privacy\AccountClosure`): app (Perfil › Privacidade e meus dados), portal (`POST /privacidade/excluir-conta`) e API `POST /api/v1/resident/account/delete` com `{password, confirm: "EXCLUIR"}`. Limite: 5 tentativas em 15 minutos.
   - Apaga na hora os dados da linha de `users` (nome vira "Conta excluída", e-mail `conta-excluida-{id}@excluida.invalid`, CPF, RG, telefones, nascimento, foto, senha aleatória, conta inativa pela ADR 0824), papéis, liberações, acesso a condomínios, 2FA, códigos de recuperação, pedidos de senha, avisos no celular, todas as sessões e a foto do perfil. A linha fica, com o id, porque auditoria, chamados e registros apontam para ela.
   - O cadastro de morador da unidade, boletos, acordos, atas e portaria ficam (guarda legal). O pedido abre o chamado LGPD de exclusão (ADR 0604) antes de apagar, para a equipe anonimizar o cadastro quando a pessoa sair (ADR 0330).
   - Conta da equipe (`erp.access`) e o usuário principal são recusados.
   - Página pública para o Google: artigo `/suporte/app-morador/excluir-minha-conta` da Central de Ajuda (app, navegador e SAC por e-mail).
3. **Build pelo EAS** nos 6 apps: `eas.json` com os perfis `preview` (instalação interna) e `production` (número do build automático, `appVersionSource: remote`), `EXPO_PUBLIC_API_URL` da produção (morador em `app.connectcondominios.com.br`, equipe em `erp.connectcondominios.com.br`), envio para a faixa interna do Google como rascunho. `app.json`: versão 1.0.0 e `ios.config.usesNonExemptEncryption: false` (só HTTPS, sem pergunta de exportação de criptografia a cada envio).
4. Passo a passo do que o Djalma preenche nas lojas: `docs/process/LOJAS_APPS.md`.

## Consequências
- Testes: `StoreReviewAndAccountClosureIntegrationTest` (demonstração isolada, senha nova, recriar sem tocar no condomínio real, recusa de e-mail real, exclusão com senha e palavra, sessão derrubada, cadastro mantido, chamado LGPD, recusa de conta da equipe), `__tests__/privacy.test.ts` do app (palavra EXCLUIR), `LafayetteSampleIntegrationTest` (remove pelo `CondominiumPurge`).
- O Admin global vê o "Residencial Belas Artes" na lista de condomínios e nos totais gerais enquanto ele existir: valores pequenos (R$ 685,00 por mês). Remover com `--remover` quando as lojas aprovarem e não houver revisão pendente.
- Contas individuais (pessoa física) na Apple e no Google: a Apple pede que app com serviço financeiro seja enviado pela empresa (5.1.1(ix)) e o Google exige 12 testadores por 14 dias na conta pessoal nova. Recomendado passar para conta de organização com o D-U-N-S da Connect antes do primeiro envio.
- Os apps da equipe não passam pela revisão agora. O Ponto pede GPS a 30 m do prédio (ADR 0798) e a Portaria um código de 24 h: para a loja aberta precisariam de um modo de demonstração, que fica para depois.
