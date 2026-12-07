# ADR 0794 — App Leituras: continua conectado e abre com Face ID / digital

- Status: Aceito
- Data: 06/12/2026
- Versões: app Leituras 1.2.0 (junto com os ADRs 0783, 0784 e 0788, ainda não publicados)

## Contexto

Djalma (06/12): o leiturista não deve ter de sair e entrar toda vez; o app deve ficar com a sessão salva e abrir com
Face ID ou digital.

- CONFIRMADO: o app Leituras já guardava o token Bearer da equipe no cofre do celular (expo-secure-store, ADR 0660),
  que vale 90 dias e cai com 30 dias sem uso; não havia trava por biometria.
- CONFIRMADO: o Meu Dia já tem a trava (ADR 0667): `biometrics.ts`, `LockScreen`, estado `locked` no
  `AuthContext` e a chave em Conta.

## Decisão

- Reuso do Meu Dia, sem código novo de segurança: `src/auth/biometrics.ts` (expo-local-authentication), `LockScreen`
  e o estado `locked` no `AuthContext`, com a chave própria `connect.leituras.biometric`.
- Ligado, pede Face ID / digital ao abrir e ao voltar de mais de 5 minutos em segundo plano. Se falhar, o sistema
  oferece o código do celular; "Entrar com e-mail e senha" sai do aparelho.
- Diferença do Meu Dia: logo depois de entrar com a senha (e o código de 2 etapas, se houver), o app **oferece uma
  vez** ligar a biometria. A chave continua em Conta.
- A biometria só destrava o token do cofre; a senha nunca é guardada e o servidor não muda.

## Consequências

- Funciona no Expo Go (o módulo vem nele) e no app compilado (`faceIDPermission` no app.json).
- Testes: os de `biometricLabel` vieram do Meu Dia. Não testado em celular de verdade nesta entrega.
