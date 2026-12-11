# Connect ERP 1.11.13

11/12/2026 (ADR 0826). Pedido do Djalma: lista de presença no menu de assembleias, para assinar na presencial e montada pela equipe na online.

- Cartão **Lista de presença** na Assembleia Virtual (detalhe da assembleia) e na Listagem de presenças, que agora também abre a assembleia convocada.
- **Lista para assinar** (PDF em papel timbrado): título com o tipo, o condomínio, o CNPJ e a data por extenso; assembleia, 1ª e 2ª convocação e local; unidades por bloco, uma linha por proprietário e inquilino, linha em branco para unidade sem morador, linhas para procuradores e as assinaturas da mesa.
- **Lista online** (virtual e híbrida, a partir de convocada): a equipe adiciona cada participante (morador, ou procurador pela unidade com nome e CPF), com data, hora de entrada, tempo de chamada e votação; troca a votação ou a unidade na tabela e tira a linha.
- **Importar do Google Meet (opcional)**: o relatório de presença do Meet em CSV, ligado ao morador pelo e-mail ou pelo nome; importar de novo troca só as linhas do Meet.
- **Registrar presença das unidades**: com a assembleia aberta, as unidades da lista viram presença, com a regra do voto de sempre.
- **Lista de presença online** (PDF no modelo da ata): Unidade, Nome, Documento, Data, Hora, Tempo de chamada e Votação. Download da lista em PDF, Excel ou CSV.
- API: `GET /assemblies/{id}/attendance-sheet/pdf`, `GET|POST /assemblies/{id}/online`, `GET /assemblies/{id}/online/pdf`, `POST /assemblies/{id}/online/import`, `POST /assemblies/{id}/online/check-in`, `POST /assemblies/{id}/online/{row}`, `…/{row}/vote`, `…/{row}/delete`.

Migrations novas: `20261211_2140_assembly_meet_attendance` e `20261211_2141_versions_erp_1_11_12` (com down).
