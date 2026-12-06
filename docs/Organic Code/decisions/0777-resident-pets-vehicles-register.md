# 0777 — Morador cadastra e tira veículo e pet pelo aplicativo

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.43
- Relacionadas: 0302 (aplicativo do morador), 0303 (app nativo), revisão de 15/11 etapa 4 (moradores da unidade)

## Contexto

No teste do app do morador (06/12), o Djalma não conseguiu cadastrar veículo nem pet na tela Unidade, na web e no
celular. CONFIRMADO no código: não era permissão nem erro de formulário. A tela só listava (`ResidentPortal::petsVehicles`,
GET `/resident/pets-vehicles`), e o app nativo dizia "Algo errado? Peça a correção à administração". Não havia rota de
gravação. O Djalma espera que o morador cadastre.

## Decisão

- Serviço `ResidentPetsVehicles`: lista (com `id` e `can_manage`), cadastra e tira veículo e pet da unidade do vínculo.
- Quem pode: proprietário, inquilino e morador. O responsável financeiro só vê (403 `not_allowed`).
- Mesmo cadastro do ERP (Veículos e Animais de estimação), pelo `RegistryService::createForResident`: placa validada e
  normalizada, placa repetida no condomínio recusada, condomínio e unidade sempre do vínculo, auditoria de criação.
  Campos do morador em `RESIDENT_FIELDS`; a **vaga** fica com a administração. Responsável/tutor = nome do morador.
- "Tirar" = exclusão lógica só na própria unidade, com auditoria (`channel = resident_app`).
- Sem função nova na matriz de Permissões de Moradores: a lista já aparecia para qualquer vínculo (escopo congelado).
- Web: formulários em "Cadastrar veículo" e "Cadastrar pet" na tela Unidade, botão Tirar com confirmação, CSRF e
  limite de ações. Rotas `POST /minha-unidade/veiculos`, `/minha-unidade/pets` e `/{id}/remover`.
- API: `POST /api/v1/resident/vehicles`, `/resident/pets`, `/resident/vehicles/{id}/remove`, `/resident/pets/{id}/remove`
  (OpenAPI atualizado). App nativo: botões Cadastrar e Tirar em "Pets e veículos"; o atalho Pets abre com os pets em cima.

## Consequências

- A portaria e a administração veem na hora o que o morador cadastrou (mesma tabela).
- Teste: `ResidentAppIntegrationTest::testResidentAddsAndRemovesVehiclesAndPetsInOwnUnitOnly`.
