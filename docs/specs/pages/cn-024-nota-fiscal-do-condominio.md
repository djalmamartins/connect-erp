# CN-024 — Nota fiscal do condomínio

- Rota: `/erp/condominios/nota-fiscal` (lista) e `/erp/condominios/nota-fiscal?condominio=ID` (Panel + `NfseScreens`, template `pages/condominiums/nfse`)
- API: `GET /api/v1/condominiums/{id}/nfse`, `POST /api/v1/nfse-documents/{id}/issue` (`CondominiumNfseApi`)
- Situação: CONFIRMADA (pedido do Djalma 05/12/2026; ADR 0764). Emissão real PENDENTE de teste na produção restrita.
- Permissões: `erp.access` + `erp.nfse.view`; gravar, enviar certificado e emitir exigem `erp.nfse.manage`
  (Desenvolvedor, Administrador global e Gerente; Financeiro e Auxiliar administrativo só veem).

## Conteúdo

- **Lista** (sem condomínio): cada condomínio do escopo com a situação fiscal, a parte das taxas na receita e o certificado.
- **Taxas na receita**: barra com a porcentagem das taxas nas receitas pagas dos últimos 12 meses e a marca dos 80%.
- **Situação fiscal**: Não obrigado (padrão) / Taxas abaixo de 80% / Regime regular; início; momento (no pagamento
  ou manual); município IBGE; série; cIndOp, CST, cClassTrib e NBS (do contador).
- **Certificado digital A1**: enviar .pfx/.p12 e senha; cartão com "Certificado válido até", titular, CNPJ e emissor
  (verde, amarelo a 30 dias, vermelho vencido); Trocar e Remover. Sem exportar.
- **Notas**: data do pagamento, unidade, tomador (CPF/CNPJ mascarado), valor, situação, número; Baixar XML, Ver DPS,
  Emitir (manual) e Tentar de novo.

## Regras

- Escopo por condomínio (ADR-002); fora do escopo = 404.
- Certificado: senha certa, dentro da validade, CNPJ igual ao do condomínio; cifrado com `CONNECT_BANK_VAULT_KEY`;
  10 envios por hora por usuário; auditado.
- Só "Regime regular" emite sozinho; exatamente 80% não conta como abaixo.
- Produção restrita por padrão; produção só com a chave do Modo de teste num servidor de produção.
- Formulários com CSRF e PRG; downloads com `Cache-Control: no-store, private`.

## Testes

- `tests/legacy/Unit/NfseCondominiumTest.php`, `tests/erp/render-smoke.php` (CN-024).

## Chave "Nota para moradores" (ADR 0808, 09/12/2026)

| Regra | Situação |
|---|---|
| Chave global `nfse.residents_enabled`, desligada por padrão; desligada, nenhuma nota sai para proprietário ou inquilino | CONFIRMADO (pedido do proprietário) |
| Botão Ligar/Desligar com confirmação na tela, para quem tem `erp.nfse.manage` e acessa todos os condomínios | CONFIRMADO |
| Nota ao morador só é devida no condomínio que optou pelo regime regular (LC 214, art. 26; Receita e CGIBS, 27/11/2026) | CONFIRMADO |
