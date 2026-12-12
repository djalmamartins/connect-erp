# Apps nas lojas da Apple e do Google (ADR 0835)

Primeira versão: **só o Connect Morador vai para a loja aberta** (decisão do Djalma, 12/12/2026). Os 5 apps da equipe
(Meu Dia, SAC, Leituras, Ponto, Portaria) vão pelo **TestFlight** (iPhone) e pelo **teste interno** do Google Play
(Android): sem revisão, sem conta de demonstração, só para quem a Connect convidar.

| App | Bundle ID / pacote | Servidor | Onde |
| --- | --- | --- | --- |
| Connect Morador | `br.com.connectcondominios.morador` | `https://app.connectcondominios.com.br` | App Store e Google Play (abertos) |
| Meu Dia Connect | `br.com.connectcondominios.meudia` | `https://erp.connectcondominios.com.br` | TestFlight e teste interno |
| Connect SAC | `br.com.connectcondominios.sac` | idem | TestFlight e teste interno |
| Connect Leituras | `br.com.connectcondominios.leituras` | idem | TestFlight e teste interno |
| Connect Ponto | `br.com.connectcondominios.ponto` | idem | TestFlight e teste interno |
| Connect Portaria | `br.com.connectcondominios.portaria` | idem | TestFlight e teste interno |

Todos na versão **1.0.0**. O número do build sobe sozinho a cada `eas build` (`autoIncrement`, guardado na Expo).

## 0. Antes de tudo: conta de empresa

As duas contas foram abertas como **pessoa física**. Recomendado trocar antes do primeiro envio:

- **D-U-N-S da Connect** (gratuito): pedir em developer.apple.com/enroll/duns-lookup com o CNPJ, a razão social e o
  endereço. Sai em alguns dias úteis.
- **Apple**: pedir a conversão da conta individual para organização em developer.apple.com/contact (Membership).
  A regra 5.1.1(ix) da Apple pede que app com serviço financeiro (o Morador mostra boletos e Pix) seja enviado pela
  empresa. Com conta individual, o vendedor na loja aparece com o nome pessoal.
- **Google**: a conta não muda de tipo. Abrir uma conta nova como **Organização** (US$ 25, com o D-U-N-S). Conta
  pessoal nova só publica depois de um **teste fechado com 12 pessoas por 14 dias seguidos**, e mostra o endereço
  pessoal na loja.

## 1. Conta de demonstração para a revisão (produção)

No servidor (SSH da hospedagem), dentro de `~/connect`:

```bash
if [ "$(whoami)" != "u807812373" ]; then echo PARE; else
  cd ~/connect && php tools/lojas/conta-revisao.php --criar
fi
```

Mostra o e-mail (`revisao.lojas@connectcondominios.com.br`) e uma senha nova. É um morador do apartamento 101 do
**Residencial Belas Artes** (Belo Horizonte-MG), condomínio fictício com 6 apartamentos, boletos, comunicados,
encomendas, pet, regulamento e áreas para reservar. Ninguém da demonstração tem CPF, e-mail ou telefone, e o revisor
só enxerga esse apartamento.

- Antes de cada envio às lojas: `--recriar` (apaga e cria de novo, senha nova).
- Rodar de novo troca a senha: atualize nas duas lojas.
- Quando não houver revisão pendente e quiser limpar: `--remover`.
- O Admin global vê o Belas Artes na lista de condomínios enquanto ele existir.

## 2. Preparar o build (no Mac, uma vez por app)

```bash
npm install -g eas-cli
eas login                      # conta Expo da Connect
cd apps/morador && eas init    # liga o app a um projeto na Expo (grava o projectId no app.json; faça commit)
```

Push no Android: crie o projeto no Firebase com o pacote `br.com.connectcondominios.morador`, gere a chave da conta de
serviço (FCM V1) e envie com `eas credentials` > Android > Google Service Account. No iPhone o `eas build` cria a
chave de push (APNs) sozinho quando você entra com a conta Apple.

## 3. Gerar e enviar

```bash
cd apps/morador
eas build --platform all --profile production   # pede login da Apple na primeira vez; cria certificados
eas submit --platform ios --latest              # vai para o App Store Connect (TestFlight)
eas submit --platform android --latest          # vai para o teste interno do Google, como rascunho
```

O primeiro envio ao Google precisa ser à mão: baixe o `.aab` do build na Expo e suba em Play Console › Testar e
lançar › Teste interno. A partir do segundo, o `eas submit` funciona (precisa da chave da conta de serviço do Google
Play em `eas credentials`).

Apps da equipe: o mesmo, em cada pasta (`apps/meu-dia`, `apps/sac`, ...). No iPhone, só até o TestFlight.

## 4. App Store Connect (Morador)

**Meus apps › + › Novo app**: plataforma iOS, nome na loja (sugestão: "Connect Condomínios - Morador"; "Connect
Morador" se estiver livre), idioma Português (Brasil), bundle `br.com.connectcondominios.morador`, SKU `connect-morador`.

| Campo | O que pôr |
| --- | --- |
| Política de privacidade (URL) | `https://connectcondominios.com.br/politica-de-privacidade` |
| URL de suporte | `https://connectcondominios.com.br/suporte` |
| Categoria | Estilo de vida (secundária: Utilidades) |
| Classificação etária | Responder "Nenhum" em tudo: 4+ |
| Preço | Gratuito |
| Capturas de tela | iPhone 6,9" (1320 × 2868 ou 1290 × 2796), de 3 a 10. iPad não precisa (o app é só de iPhone). |
| Texto promocional, descrição, palavras-chave | Texto do condomínio: boletos, 2ª via, Pix, reservas, chamados, comunicados, encomendas, prestação de contas |
| Copyright | 2026 Connect Condomínios (razão social) |

**Privacidade do app** (os "rótulos"): dados coletados, todos **ligados à pessoa** e **sem rastreamento**:
- Informações de contato: nome, e-mail, telefone (funcionalidade do app).
- Identificadores: ID do usuário; ID do aparelho (token de aviso no celular).
- Fotos: foto do perfil e fotos anexadas a chamados.
- Conteúdo do usuário: texto dos chamados e ocorrências.
- Informações financeiras: "Outras informações financeiras" (boletos e pagamentos do condomínio).
- Não marcar localização, saúde, contatos do celular, histórico de navegação nem anúncios.

**Informações para a revisão do app**:
- Login necessário: marcar. Usuário e senha do passo 1.
- Contato: nome, telefone e e-mail do Djalma.
- Notas (em inglês, cole assim):

> Connect Morador is the resident app of Connect Condomínios, a condominium management company in Minas Gerais,
> Brazil. Accounts are created by invitation from the management company, so we provide a demo resident account in a
> fictitious building (Residencial Belas Artes, apartment 101). You can see the condominium fees (boletos), book common
> areas, open service tickets, read announcements and documents. Account deletion: Profile > Privacidade e meus dados >
> Excluir minha conta (password + the word EXCLUIR). Payments are made outside the app through the Brazilian bank slip
> (boleto) or Pix; the app does not sell digital goods.

**Criptografia**: já respondida no build (`usesNonExemptEncryption: false`, só HTTPS).

## 5. Google Play Console (Morador)

**Criar app**: nome, idioma Português (Brasil), App, Gratuito, aceitar as declarações.

Em **Conteúdo do app** (painel › "Configurar o app"):

| Seção | O que pôr |
| --- | --- |
| Política de privacidade | `https://connectcondominios.com.br/politica-de-privacidade` |
| Acesso ao app | "Todas ou algumas funcionalidades são restritas": usuário e senha do passo 1 e as mesmas notas da Apple |
| Anúncios | Não tem anúncios |
| Classificação do conteúdo | Questionário: categoria "Utilitário, produtividade, comunicação ou outro", respostas "Não" |
| Público-alvo | 18 anos ou mais |
| Segurança dos dados | Coleta: nome, e-mail, telefone, ID do usuário, fotos, mensagens no app (chamados), outras informações financeiras, ID do aparelho (avisos). Nada compartilhado com terceiros. Dados criptografados em trânsito: Sim. Pessoa pode pedir exclusão: Sim |
| Exclusão de conta (URL) | `https://connectcondominios.com.br/suporte/app-morador/excluir-minha-conta` |
| Recursos financeiros | O app não oferece serviço financeiro próprio: só mostra a cobrança do condomínio. Marcar "Nenhum" se a lista não tiver algo como "boletos do condomínio" |
| Apps governamentais | Não |

**Página da loja**: ícone 512 × 512 (`apps/morador/assets`), imagem de destaque 1024 × 500, de 2 a 8 capturas de
celular (mínimo 1080 de largura), descrição curta (até 80 caracteres) e completa.

**Testar e lançar**: Teste interno primeiro (até 100 e-mails, sem revisão). Conta pessoal: Teste fechado com 12
pessoas por 14 dias antes de pedir a Produção. Conta de organização: pode ir direto para Produção.

## 6. Apps da equipe sem revisão

- **iPhone (TestFlight interno)**: cada pessoa da equipe vira usuário do App Store Connect (Usuários e acesso › +,
  papel "Marketing" ou "Atendimento ao cliente" basta) e entra no grupo de teste interno do app. Ela instala o
  TestFlight e recebe o convite por e-mail. Até 100 pessoas. **Cada build vale 90 dias**: gerar um novo antes disso.
- **Android (teste interno)**: Play Console › o app › Teste interno › Testadores: lista de e-mails Google da equipe.
  Ela abre o link de participação e instala pela Play Store. Sem prazo de validade.
- Mais tarde, para a loja sem convite: Apple "distribuição não listada" (pedido em developer.apple.com/contact/request/unlisted-app)
  e Google "teste fechado" ou produção. O Ponto e a Portaria vão precisar de um modo de demonstração (GPS no prédio e
  código de 24 h não funcionam para o revisor).

## 7. Conferência antes de enviar

- [ ] `php tools/lojas/conta-revisao.php --recriar` e entrar no app com a senha nova.
- [ ] Testar Excluir minha conta com uma conta de teste (não a do revisor).
- [ ] Política de privacidade e Termos publicados no Studio, com CNPJ e encarregado (Configurações).
- [ ] Artigo `/suporte/app-morador/excluir-minha-conta` abre sem login.
- [ ] Capturas de tela com o Belas Artes (dados fictícios, nada de morador real).
