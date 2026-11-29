# AP-017 — Votação

- **Domínio:** cadastros
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/cadastro/votacao/lis`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 9
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0088, 0107, 0145 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Conduzir a votação de uma assembleia aberta, item por item: abrir a votação do item, registrar o voto de cada
unidade presente e apurar pelo quórum do item.

## Campos, controles, filtros, colunas e links
- Abre na assembleia aberta mais recente do escopo ou na de `?assembleia=ID`.
- Pauta com cada item, base do voto, quórum, situação e resultado; botões "Abrir votação" e "Apurar".
- Registro do voto (sim, não ou abstenção): só oferece unidades presentes, quites e que ainda não votaram no item em votação.
- API REST: `POST /api/v1/assemblies/{id}/items/{item}/start`, `POST /api/v1/assemblies/{id}/items/{item}/votes` (`{unit_id, choice}`) e `POST /api/v1/assemblies/{id}/items/{item}/close`.

## Modelo de dados e dependências
- Um item em votação por vez; um voto por unidade e item em `erp_assembly_votes`, com o peso do momento.
- O peso é a fração ideal (precisa estar cadastrada) ou 1 por unidade, em milionésimos, sem ponto flutuante.
- Apuração (`decide`, regra pura) sobre o total do condomínio no momento:
  - simples: mais sim do que não entre os votos;
  - absoluta: sim acima da metade do total;
  - dois terços: sim em pelo menos dois terços do total;
  - unanimidade: sim igual ao total.
- O voto trava o item em modo compartilhado e a apuração trava o item antes de somar, para nenhum voto entrar depois (ADR 0107).
- O resultado fica em `result_json` e aparece no Parecer (AP-092).

## Permissões e segurança
- `erp.assemblies.view` para ver e `erp.assemblies.manage` para abrir, votar e apurar; o menu esconde a tela de quem não tem a permissão (ADR 0685).
- Unidade sem presença, inadimplente na entrada ou que já votou no item é recusada pela API.
- Cada voto e apuração vai para a auditoria.

## UI e estados
- Sem assembleia aberta: "Nenhuma assembleia aberta", com o caminho para abrir na Assembleia Virtual (AP-018).

## Critérios de aceite
- [x] Voto único, pesos, quóruns e apuração cobertos por `AssembliesTest` e `AssembliesIntegrationTest`
- [x] Tela coberta por `AssemblyScreensIntegrationTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- O voto é registrado pela equipe na mesa; não há voto do morador pelo aplicativo.
