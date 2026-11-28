# 0695 — App Leituras: leitura de água, gás e energia pelo celular, com a foto, direto no ERP

- Status: Aceito
- Data: 28/11/2026
- Pedido: Djalma, 28/11/2026 12:10 (Brasília): aplicativo para iPhone e Android "para poder fazer a leitura mês a mês,
  para ficar já cair direto no sistema"; "pela localização ele já pega os dados do prédio"; "abrisse a câmera e quando
  eu tirasse a foto já conseguisse fazer a leitura [...] da numeração e preencher os campos"; ícone "verde clarinho no
  fundo com o floral transparente e [...] o desenho de um relógio no meio"; "água, gás, e todos os tipos de leitura que
  a gente precisar". Prévias em `/mnt/project-files/app-leituras/` (ícone A hidrômetro e B gota, seis telas). Às 12:43
  aprovou o **ícone A** e as telas.

## Decisão

1. **App novo `apps/leituras`** (Expo 58, a mesma base de `apps/sac` e `apps/meu-dia`): login da equipe pelo token
   Bearer (ADR 0660), abas Leituras (Início), Prédio, Enviar e Conta; telas Escolher o prédio, Leitura (câmera +
   conferência) e Enviado. Ícone A aprovado: verde-clarinho `#dcf3e5→#b9e4ca`, floral Connect branco transparente e
   hidrômetro em `#078b4c`; botões verde Connect. Fonte dos ícones em `/mnt/project-files/app-leituras/fonte/icone.js`.
2. **Prédio pela localização**: usa o ponto do condomínio que a vistoria já tem (`condominium_geolocations`, ADR 0015),
   sem tabela nova. "Estou no prédio" = dentro do raio do ponto, com mínimo de 300 m (GPS fraco no subsolo). Prédio
   sem ponto vem no fim da lista; a equipe pode guardar a posição do celular como ponto **só quando ainda não existe**
   (o ponto da vistoria nunca é trocado pelo app). Sem localização, escolhe-se na lista.
3. **Leitura dos números na foto no próprio celular** (`expo-text-extractor`: Vision no iOS, ML Kit no Android). A
   imagem não sai do aparelho para ser lida e não há serviço pago. A moldura da câmera é levada para a foto e só o
   recorte é lido. Entre as leituras possíveis (0 a 3 casas decimais, letras parecidas trocadas por algarismos), ganha
   a que não volta para trás e cujo consumo fica mais perto da média da unidade; nada plausível = a pessoa digita. No
   Expo Go o módulo nativo não existe: o app pede o número digitado e o resto funciona. A pessoa **sempre confere**.
4. **Grava pela regra da tela Leituras** (`MeterReadings::record`: consumo, tarifa vigente, mês fechado, cobrada não
   muda) e guarda junto, em `erp_meter_readings` (migration `20261128_1600`): `source` (erp|app), `ocr_reading` (o que
   o app leu, para medir a leitura automática), `notes`, `photo_path`/`photo_sha256` e `latitude`/`longitude` do
   aparelho (evidência, como na vistoria). A foto passa pelo `PhotoStorage` da vistoria (tipo pelo conteúdo, até 15 MB,
   regravada em JPEG sem EXIF, 1600 px) numa área própria `meter-readings` (pasta privada ou OneDrive, ADR 0374), que
   entra no backup dos arquivos. Foto inválida não deixa leitura; leitura recusada apaga a foto gravada; correção troca
   a foto e apaga a antiga.
5. **Fora do normal**: o app usa as regras da Conferência das leituras (ADR 0220: acima de 2× a média, abaixo da
   metade, consumo zero) e pede confirmação. Na tela Leituras do ERP, com um condomínio na barra superior, a coluna
   Situação mostra o aviso ("Consumo 3,1× a média", "Consumo zero"...) e há um alerta com o total; a leitura do app
   tem o link **Foto do app**. Não existe tela separada de conferência: o aviso fica onde se fatura.
6. **Sem internet**: toda leitura conferida entra numa fila no celular (arquivo do app, com a foto copiada) e o app
   tenta mandar na hora. Falta de conexão espera; recusa do ERP fica marcada com o motivo para corrigir ou apagar.
   Repetir o envio corrige a mesma leitura (relógio + competência é único), então não duplica. Relógio **pulado** (sem
   acesso, quebrado) fica só no celular até o fim do mês. Ao sair da conta, fila e fotos são apagadas.
7. **API** (OpenAPI, tag Leituras): `GET /meter-readings/app/buildings`, `GET /meter-readings/app/route`,
   `POST /meter-readings/app/readings` (multipart), `POST /meter-readings/app/buildings/{id}/location` e
   `GET /meter-readings/{id}/photo` (também usado pela tela do ERP). Permissões da tela: `erp.meter_readings.view` para
   ver e `.manage` para gravar; escopo por condomínio (fora = 404). `/team/me` ganha `can_view_meters` e
   `can_record_meters`. Ponte do laboratório: `PONTE_APP=leituras` (só login e leituras), `tools/app-leituras/celular.sh`
   nas portas 8093/8084.

## Tipos de leitura

O ERP tem hoje água, gás e energia (`erp_meters.kind`). O app mostra todos os tipos que o prédio tiver. Um tipo novo
(água quente, por exemplo) precisa ampliar o enum das três tabelas, as tarifas e as telas, numa ADR própria, quando o
Djalma disser qual.

## Pendente (depende do Djalma ou de conta externa)

- Build do app nas lojas e build de desenvolvimento com a leitura automática: contas Apple/Google e EAS da Connect.
- Medir o acerto da leitura automática em relógios reais (`ocr_reading` × `reading`).

## Consequências

- Nenhum dado de morador sai na API do app (só unidade, relógio e consumo). Foto sem EXIF.
- Leitura pelo app e pela tela têm a mesma regra e o mesmo histórico (auditoria).
- A tela Leituras faz uma consulta a mais (Conferência) quando há condomínio na barra superior.
