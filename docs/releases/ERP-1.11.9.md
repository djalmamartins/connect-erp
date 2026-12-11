# Connect ERP 1.11.9

11/12/2026 (ADR 0822). Vistoria do primeiro condomínio numa cópia igual à produção (banco do zero, só o Admin global, exec/passthru/shell_exec/proc_open desligados).

- Configurações › Integrações › Ligação com o Connect Talk: o endereço salva colado como está no navegador (`talk.connectcondominios.com.br`, `https://talk.connectcondominios.com.br/login`). O sistema guarda só a origem (`https://talk...`) e salva mesmo com o Talk desligado. Antes o navegador recusava sem `https://` e o servidor recusava com caminho no fim.
- Boleto impresso (QR Code do app) e todo link do app do morador ou do site feito numa tela do ERP: vão para `www.<domínio>/app` e `www.<domínio>`. Desde a 1.11.3 (ADR 0813) iam para `erp.<domínio>/app`, que abria o login da equipe.
- Configurações › Usuários do sistema: conta criada sem o e-mail de senha sair (SMTP fora do ar, modo de teste sem caixa) mostra aviso em vez de "e-mail enviado".
- Financeiro › Faturas › Preparar fatura: atalho para Configurações › Tipos de faturas, porque a instalação nova vem sem nenhum tipo.

Migration nova: `20261211_0130_versions_erp_1_11_9` (com down).
