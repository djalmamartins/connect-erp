# Fontes do site, da Central de Ajuda e dos e-mails

Servidas daqui mesmo, sem Google Fonts (ADR 0733): o navegador do visitante não fala com o Google antes do aceite
dos cookies (LGPD, ADR 0604). `fonts.css` declara as famílias; as páginas carregam só esse arquivo.

| Arquivo | Família | Pesos | Licença |
| --- | --- | --- | --- |
| `DMSans-latin.woff2`, `DMSans-latin-ext.woff2` | DM Sans (variável) | 400 a 700 | SIL OFL 1.1, `DMSans-OFL.txt` |
| `Montserrat-site-latin.woff2`, `Montserrat-site-latin-ext.woff2` | Montserrat (variável) | 600 a 800 | SIL OFL 1.1, `Montserrat-OFL.txt` |
| `Inter-latin.woff2`, `Inter-latin-ext.woff2` | Inter (variável) | 400 a 800 | SIL OFL 1.1, `Inter-OFL.txt` |
| `MaterialSymbolsOutlined.woff2` | Material Symbols Outlined | 400, sem preenchimento, 24 px | Apache 2.0, `MaterialSymbols-LICENSE-Apache-2.0.txt` |

Baixados do Google Fonts em 29/11/2026 só com os subconjuntos latin e latin-ext. A Montserrat 400 a 700 do Organic
continua em `container/shared/assets/organic/fonts/`. Para trocar um peso, baixe de novo a família com o peso novo
e atualize o `font-weight` em `fonts.css`.
