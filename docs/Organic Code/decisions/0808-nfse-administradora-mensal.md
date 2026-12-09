# 0808 — Nota fiscal da Connect para cada condomínio todo mês (NFS-e Nacional) e chave da nota para moradores

- Status: Aceito
- Data: 09/12/2026
- ERP: entra na 1.11.0 (versão de produção, decisão do Djalma de 09/12; o número é trocado pela thread da versão de produção)
- Relacionadas: 0402 (honorários e pedido da nota), 0764 (nota do condomínio, mesmo motor), 0728 (modo de teste), 0703 (Minha empresa)

## Contexto

Em 09/12 o Djalma pediu que o ERP emita a nota fiscal da administradora (Connect, em Conselheiro Lafaiete-MG) para
cada condomínio, todo mês, cobrando os honorários, e disse achar que "não vai poder mais emitir pela prefeitura". Pediu
também a análise de quando o condomínio deve nota para inquilino ou proprietário e um botão que desligue essa nota.
É exceção pedida por ele ao escopo congelado da produção.

CONFIRMADO (pesquisa de 09/12/2026):
- Resolução CGSN 191/2026 (DOU 10/08/2026), art. 1º, que muda o art. 59 da Resolução CGSN 140: a ME e a EPP do
  Simples Nacional usam **obrigatoriamente** a NFS-e de padrão nacional (emissor web ou API) a partir de **1º/11/2026**.
- Portal da NFS-e (gov.br/nfse, Monitoramento das adesões): todos os 5.571 entes aderiram ao padrão nacional.
- Comunicado da Secretaria da Fazenda de Conselheiro Lafaiete (republicado; o site da prefeitura não abriu daqui):
  desde 1º/11/2026 a empresa do Simples emite só pelo Emissor Nacional e o sistema municipal fica vedado para isso.
- Nota do condomínio (Receita/CGIBS, 27/11/2026, sobre a LC 214/2025, art. 26): o condomínio não é contribuinte do
  IBS/CBS. Nota em todas as cobranças (taxas inclusive, tomador = quem paga) só se optou pelo regime regular. Com as
  taxas abaixo de 80% da receita, a nota é só das outras receitas (aluguel de loja, antena, propaganda), para quem
  aluga. Nos demais, nenhuma. Obrigação adiada para 1º/1/2027 (Ato Conjunto RFB/CGIBS 7/2026).

INFERIDO (confirmar no primeiro envio à produção restrita e com o contador):
- cTribNac 17.12.01 (LC 116, administração de bens e negócios de terceiros), ISS do município do prestador, não retido.
- opSimpNac 3 + regApTribSN 1 para ME/EPP; pTotTribSN opcional; ordem das tags pelas notas técnicas.

PENDENTE (precisa-djalma): regime tributário, inscrição municipal, CNPJ no Studio, e-CNPJ A1 da Connect, alíquotas e
códigos do IBS/CBS do contador; CNPJ de cada condomínio.

## Decisão

1. **Mesmo motor da nota do condomínio** (API da Sefin Nacional, mTLS e DPS assinada), com a Connect como prestadora
   e o condomínio (CNPJ) como tomador: `CompanyDpsXml` (regra pura) e `CompanyNfse` (envio, fila e cron).
2. **Pedido vira nota**: `erp_nfse_requests` ganha ambiente, origem (manual/mensal), série/número/Id da DPS,
   tentativas, mensagem, XML da nota e data. Situações: Solicitada, Falta dado, Emitida, Recusada pela Receita, Sem
   resposta (até 6 tentativas), Cancelada. Botões Emitir agora / Tentar de novo, Conferir (XML da DPS) e XML.
3. **Todo mês**: `tools/nfse-administradora.php`, diário no `cron.sh`. Com "Emitir sozinha todo mês" ligado, a partir
   do dia escolhido (1 a 28) pede a nota do mês de cada contrato ativo (um pedido por contrato e competência) e envia.
4. **Dados fiscais e certificado da Connect** (`erp_company_nfse`, linha única): no quadro "Nota fiscal da Connect" de
   Condomínios › Honorários, só com `erp.company_finance.manage` (Administrador global). O certificado é conferido
   (senha, validade, CNPJ igual ao do Studio) e guardado cifrado no `BankVault`; nunca volta para a tela.
   Município padrão 3118304 (Conselheiro Lafaiete).
5. **Chave "Nota para moradores"** (`nfse.residents_enabled`, global, **desligada**): em Condomínios › Nota fiscal,
   botão Ligar/Desligar com confirmação. Sem ela nenhuma nota sai para proprietário ou inquilino, mesmo com a situação
   "Regime regular". A chave geral `nfse.enabled` continua valendo para as duas notas.
6. **API REST**: `POST /api/v1/nfse-requests/{id}/issue`; `residents_enabled` em `GET /api/v1/condominiums/{id}/nfse`.
7. Migration `20261209_2200_nfse_administradora`. Sem troca de `VERSION_ERP` aqui: entra na ERP 1.11.0.

## Consequências

- Nada sai sem as duas chaves e os dados do Djalma; a produção restrita (teste) vem antes de produção.
- Cancelamento de nota autorizada (evento e101101) e DANFSe em PDF continuam fora (cancelar no Emissor Nacional).
- Lançar os honorários emitidos em Minha empresa como receita fica para a etapa 2 da Minha empresa.
