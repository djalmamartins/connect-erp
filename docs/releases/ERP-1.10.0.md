# Connect ERP 1.10.0: primeira versão de produção

Fechada em 08/12/2026 (ADR 0804). O número 1.10.0 foi escolhido pelo Djalma em 07/12 (ver
`docs/process/RELEASE_PRODUCAO.md`). Base: main em ERP 1.9.68 (PR #942), mais o que estava pronto em 08/12 (#881, #938, #939). O histórico de cada entrega fica em Studio › Versões e nas ADRs (`docs/decisions/README.md`).

## Versões que vão juntas

| Sistema | Antes (07/12) | Na produção |
| --- | --- | --- |
| ERP Connect Condomínios | 1.9.61 | 1.10.0 |
| Studio | 3.6.1 | sem mudança |
| SAC e Central de Ajuda | 1.5.0 | sem mudança |
| Site | 1.3.0 | sem mudança |
| App web do morador | 1.7.0 | sem mudança |
| App do morador (celular) | 1.5.1 | fora das lojas nesta versão |
| Meu Dia | 1.7.0 | idem |
| SAC (app) | 1.6.0 | idem |
| Leituras | 1.4.0 | idem |
| Portaria | 1.1.0 | 1.2.0 (visual novo, PR #932) |
| Ponto | 1.1.0 | 1.2.0 (visual novo e raio de 30 m, PR #933) |
| Webmail | 1.0.0 | já no ar em `email.connectcondominios.com.br` |
| Talk | 1.2.0 | roda no Raspberry Pi do escritório, não na hospedagem |

## O que esta versão entrega

- **Condomínios e cadastros:** condomínios, unidades com fração ideal e área, proprietários, inquilinos e moradores,
  síndico e conselho com mandato, imobiliárias só leitura, checklist de chegada do condomínio e vistoria em quadro.
- **Financeiro:** lançamentos com conta e comprovante, baixa e estorno, livro caixa mensal, prestação de contas em A4
  com extrato bancário e link público para os moradores, plano de contas padrão, contas fixas no Meu Dia, honorários.
- **Cobrança:** faturas e tipos de fatura, boleto único por unidade com água e gás da leitura, Pix com QR Code no
  balcão e no boleto impresso, carta de cobrança, avisos de atraso, acordos, CND que nunca sai com débito em aberto e
  declaração de quitação do inquilino. Banco de cobrança: Inter (sandbox conferido; produção depende de aprovação).
- **Ponto:** vale só a até 30 m do prédio; comprovante com Compartilhar.
- **Leituras:** relógios de água, gás e energia, tarifas com faixa pronta e tarifa fixa como na Copasa, prévia da
  cobrança do mês por unidade, divisão do gás conversor kg → m³ e tarifa fixa da água também para a unidade sem leitura no mês.
- **Assembleias e comunicação:** comunicados, editais e atas em papel timbrado, segunda chamada e convocação de
  urgência, e-mails do morador limitados aos cinco previstos.
- **Documentos:** Disco Virtual com quem vê cada arquivo, nota fiscal do condomínio (CN-024, emissão só no regime
  regular), relatórios conferidos com os do sistema anterior e impressão no papel timbrado.
- **Envio dos boletos do mês:** Enviar aos moradores na Prévia da cobrança (e-mail e WhatsApp do Talk, aos poucos) e
  Cobrança › Envio pelo WhatsApp (agendado, WhatsApp oficial, só para quem autorizou). O lado do Talk ainda precisa
  ser feito para o WhatsApp sair.
- **Equipe:** contas fixas no Meu Dia de quem está no checklist, com as previstas dos meses à frente e o aviso do
  meio-dia; Meu Dia por papel (rotinas, atrasadas, fim de semana e feriado), SAC com protocolo e chamados de todas as
  origens, papéis Admin global, Gerente, Financeiro, Operador, Auxiliar administrativo, Atendente.
- **Morador:** app web e app de celular com boletos, segunda via, Pix, chamados, ocorrências, reservas com aprovação do
  síndico, veículos, pets, documentos e convite em lista.
- **Apps da equipe:** Meu Dia, SAC, Leituras, Portaria e Ponto, com abertura padrão, trava por Face ID / digital e
  envio guardado quando falta internet (Leituras, SAC e Meu Dia).
- **Site, Studio e Central de Ajuda:** páginas e termos vindos do Studio, Studio › Versões e modo de teste, Central de
  Ajuda com artigos e prints de todas as telas.
- **API REST** `/api/v1` documentada em OpenAPI, usada pelos apps e pelo Talk.

## Segurança e operação

- Sessão segura, 2FA obrigatório para a equipe em produção, limite de tentativas por conta e por IP, CSRF, SQL com
  parâmetros, upload conferido pelo tipo real, cabeçalhos de segurança e HTTPS obrigatório.
- Isolamento por condomínio nos serviços, auditoria e itens da LGPD (aceite de termos, pedidos do titular).
- `deploy-check` que barra `.env` inseguro e contas de teste, atualização com volta automática (`update.sh`), backup
  diário cifrado no OneDrive com teste de restauração, vigia de rotinas e `/api/v1/health` para monitor externo.
- Proteção contra ataques e robôs (ADR 0799): verificação humana com Turnstile, senha vazada recusada, scripts
  fechados na CSP; IP de origem dos webhooks do banco gravado e segredo fora do log (ADR 0800).

## Fora desta versão (próximas)

- Apps nas lojas (por enquanto pelo Expo / instalação direta).
- Pagamentos a fornecedores pelo banco (AP-031), Itaú e CNAB 240, Cora, Sicoob e CondoConta (PR #727: falta o código
  do banco e a credencial do sandbox).
- NFS-e automática (etapas 2 e 3).
- Talk dentro do ERP (fica no Raspberry Pi, ligado pela API).
- Redesenho do Meu Dia no estilo Google (versão 2).

## Riscos e lacunas conhecidos

- Banco Inter em produção ainda não homologado: a cobrança real só começa com a aprovação do Djalma.
- Antivírus de upload desligado por padrão (`ERP_AV_MODE=off`), a decidir antes da abertura aos moradores.
- PHPMailer 6.12 com avisos do `composer audit`; a correção pede a versão 7.
- Testes automáticos de navegador só em Chromium; Safari, Firefox e celulares conferidos à mão pelo manual de teste.
