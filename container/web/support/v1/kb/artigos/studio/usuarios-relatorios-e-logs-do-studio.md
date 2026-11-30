---
codigo:
titulo: Usuários, relatórios de acesso, versões e logs no Studio
resumo: O que a área Gestão do Moves Studio mostra: a lista de usuários do sistema, os relatórios de acesso ao site, as versões publicadas e os logs do sistema para localizar e resolver incidentes.
categoria: studio
rota:
menu: Moves Studio > Gestão
icone: settings-outline
situacao: funciona
relacionados: painel-do-studio, configuracao-geral-do-sistema, propostas-do-site, usuarios-do-sistema
palavras: usuários, relatório, acessos, visitantes, versões, logs, incidente, erro, gestão
rascunho: nao
---

## Usuários

**Usuários do sistema** lista quem tem login. Os papéis e as permissões são cuidados no ERP: {{Abrir no ERP}} leva para lá.

Na linha de cada pessoa da equipe com papel abaixo do seu, o ícone de envelope reenvia as boas-vindas (o e-mail para criar ou trocar a senha, que vale 72 horas) e, com o celular marcado como WhatsApp, o ícone de conversa abre o WhatsApp já na conversa com ela. O lápis, no fim da linha, abre a ficha do usuário para editar. Morador recebe o convite em Proprietários e inquilinos, no ERP.

## Relatórios de acesso

```tela studio-relatorios
rota: /!/studio/reports
legenda: Relatórios de acesso
1: text=Visualizações por dia | Acessos ao site
2: text=Visitantes online | Quem está no site agora
```

Mostra as **visualizações por dia** e os **visitantes online** do site.

## Logs do sistema

```tela studio-logs
rota: /!/studio/system-logs
legenda: Logs do sistema
1: .studio-list-toolbar | Incidentes encontrados e filtros
2: .studio-content summary >> nth=0 | Abra o incidente para ver o detalhe
```

1. Em **Gestão**, abra **Log**.
2. Filtre por situação (**Abertos**, **Resolvidos**, **Ignorados**) e por nível (de Debug a Crítico).
3. Abra o incidente para ver o detalhe e marque como resolvido quando tratar.

## Versões

**Versões** guarda o histórico de cada sistema da Connect, com o número, o nome da entrega e as notas (por que a versão subiu e o que mudou). Há uma aba para cada sistema: ERP, Site, Morador (web), Morador (celular), SAC, SAC (celular), Meu Dia, Leituras, Portaria, Ponto, E-mail Connect, Connect Talk e Studio.

- A versão **atual** de cada sistema fica marcada; as anteriores ficam arquivadas, da mais nova para a mais antiga.
- A regra do número é a mesma em todos: melhoria sobe o segundo número (1.2.0 para 1.3.0) e correção sobe o terceiro (1.3.0 para 1.3.1).
- A versão do ERP que aparece no canto da tela é a maior entre a do código e a atual desta tela.
- Só a administração global publica uma versão nova.

> As **configurações** do site (nome, contato, e-mail, aparência e módulos) e as **propostas** recebidas têm artigos próprios em Configurações.
