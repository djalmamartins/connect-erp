# Connect ERP 1.11.13

11/12/2026 (ADR 0826). Pedido do Djalma: lista de presença no menu de assembleias, para assinar na presencial e pelo relatório do Google Meet na online.

- Cartão **Lista de presença** na Assembleia Virtual (detalhe da assembleia) e na Listagem de presenças, que agora também abre a assembleia convocada.
- **Lista para assinar** (PDF em papel timbrado): título com o tipo, o condomínio, o CNPJ e a data por extenso; assembleia, 1ª e 2ª convocação e local; unidades por bloco, uma linha por proprietário e inquilino, linha em branco para unidade sem morador, linhas para procuradores e as assinaturas da mesa.
- **Google Meet** (virtual e híbrida, aberta ou encerrada): envia o relatório de presença do Meet em CSV; quem entrou mais de uma vez vira uma linha com o tempo somado. Ligação ao morador pelo e-mail e depois pelo nome; o resto a equipe escolhe (morador ou só a unidade). Enviar de novo troca a lista.
- **Registrar presença das unidades**: com a assembleia aberta, as unidades ligadas viram presença, com a regra do voto de sempre.
- **Lista de presença online** (PDF no modelo da ata): Unidade, Nome, Documento, Data, Hora, Tempo de chamada e Votação. Download da tabela do Meet em PDF, Excel ou CSV.
- API: `GET /assemblies/{id}/attendance-sheet/pdf`, `GET|POST /assemblies/{id}/meet`, `GET /assemblies/{id}/meet/pdf`, `POST /assemblies/{id}/meet/check-in`, `POST /assemblies/{id}/meet/{row}`.

Migrations novas: `20261211_2140_assembly_meet_attendance` e `20261211_2141_versions_erp_1_11_12` (com down).
