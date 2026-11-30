# 0729 — Histórico de versões de todos os sistemas no Studio

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** 0715 (versão no canto do ERP), 0720 (webmail), 0721 (ponto), 0723 (vistoria em quadro), apps de celular (0303, 0659, 0660, 0695, 0696, 0697).

## Contexto

O Studio > Versões tinha só cinco produtos (Web, App, Studio, ERP e Suporte), cada um com uma linha
"Fundação" criada sozinha. O Djalma pediu que entrassem os sistemas novos e que o histórico de cada um
fosse preenchido até a versão atual, dizendo o que mudou e por que a versão subiu. O ERP está em 1.5.0 (subiu nas ADRs 0725 e 0728, de outras entregas do mesmo dia).

## Decisão

- Produtos novos em `movesos_versions.product`: `morador` (app do morador no celular), `meudia`, `sac`
  (app do SAC), `leituras`, `portaria`, `ponto`, `webmail` (E-mail Connect) e `talk` (Connect Talk, só a
  ligação com o ERP, porque o Talk é um projeto separado no Raspberry Pi). A lista fica em
  `Studio::VERSION_PRODUCTS` e vale para a tela, a publicação e a criação da tabela.
- Migration `20261129_2340_versions_history` grava o histórico montado a partir dos ADRs, com as datas das
  entregas. Cada nota tem "Por que subiu" e "O que mudou", em português simples. Antes da 1.0.0 (29/11) o
  ERP não tinha número; as versões 0.1.0 a 0.9.0 são marcos reconstruídos por fase do trabalho.
- Versões atuais: ERP 1.5.0, Site 1.3.0, Morador (web) 1.4.0, Morador (celular) 1.4.0, Studio 3.5.0,
  SAC 1.4.0, SAC (celular) 1.4.0, Meu Dia 1.5.0, Leituras 1.1.0, Portaria 1.1.0, Ponto 1.1.0,
  E-mail Connect 1.0.0 e Connect Talk 1.2.0. As constantes `VERSION_*` de `source/Boot/Settings.php`
  acompanham (o "ALFA" do app web saiu).
- A migration pode rodar de novo. Ela só reescreve as linhas "Fundação" automáticas; versão publicada à
  mão no Studio fica como está, e se alguém publicou depois dela, a versão atual dessa pessoa continua.
- A lista mostra as versões pela data de publicação (da mais nova para a mais antiga), não pela ordem
  de gravação.

## Consequências

- A cada entrega, publicar a versão do sistema que mudou em Studio > Versões (ou numa migration como esta)
  e subir a constante `VERSION_*` dele: melhoria 1.1.0, correção 1.1.1.
- O `version` do `app.json` dos apps de celular (0.1.0) não mudou: ele vale para as lojas e para as
  atualizações pelo Expo, e deve ser trocado só quando o app for publicado.
- Sem rota, permissão ou tela nova; artigo do Studio atualizado na Central de Ajuda.
- 30/11/2026: as versões que subiram depois (ERP 1.6.0, Studio 3.6.0, Morador web 1.5.0 e SAC 1.5.0, ADRs 0730
  e 0732) entraram pela migration `20261130_0100_versions_history_update`. Uma migration aplicada não pode mudar
  (checksum), então cada nova leva de versões vai num arquivo `*_versions_history_*.sql` novo. O teste aceita o
  código à frente do histórico (outra entrega do mesmo dia), mas nunca o histórico à frente do código.
