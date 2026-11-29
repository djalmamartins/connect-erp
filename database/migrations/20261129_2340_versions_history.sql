-- ADR 0729: histórico de versões de todos os sistemas no Studio > Versões.
-- Acrescenta os produtos novos e grava o histórico de cada um até a versão atual.
-- Idempotente: pode rodar de novo; versões publicadas à mão no Studio não são alteradas.
ALTER TABLE movesos_versions MODIFY product ENUM('web','app','studio','erp','support','morador','meudia','sac','leituras','portaria','ponto','webmail','talk') NOT NULL DEFAULT 'studio';

-- A versão automática "ALFA" (antes do número de versão) sai do histórico.
DELETE FROM movesos_versions WHERE version='ALFA' AND created_by IS NULL AND name='Fundação';

INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','0.1.0','Fundação do ERP','Por que subiu: Primeira versão do ERP da Connect, montada sobre o Organic Code que já tinha usuários, permissões e logs.

O que mudou:
- ERP em endereço próprio (erp.connect.lab), com o visual verde-escuro e a logo dourada da Connect.
- Login único, com verificação em duas etapas e limite de tentativas por conta e por endereço.
- Cadastro de condomínios e o motor único dos cadastros do ERP.
- Banco único MariaDB e checklist de chegada do condomínio.','archived',NULL,'2026-11-07 09:00:00'),
('erp','0.2.0','Unidades e financeiro básico','Por que subiu: Entrou o núcleo do condomínio: unidades, pessoas e o dinheiro.

O que mudou:
- Unidades, proprietários, inquilinos e moradores ligados à unidade.
- Áreas comuns, patrimônio, plano de contas, centros de custo e contas bancárias.
- Lançamentos de receitas e despesas, contas a pagar e a receber e saldo por conta.
- Lançamentos fixos do mês sem duplicar, fechamento mensal e faturas por unidade.
- Condomínio escolhido na barra de cima vale para o sistema todo.','archived',NULL,'2026-11-08 09:00:00'),
('erp','0.3.0','Cobrança e inadimplência','Por que subiu: Melhoria grande: o ERP passou a cobrar e acompanhar quem está em atraso.

O que mudou:
- Boletos, retorno e conciliação pelo adaptador bancário, só em ambiente de teste.
- Inadimplência por unidade, acordos em parcelas e quebra de acordo.
- Multa de 2%, juros de 1% ao mês e correção pelo IPCA, ajustáveis por condomínio.
- Documentos da unidade (certidão de débitos, quitação, anuência) com código de verificação.
- Leituras de consumo, Disco Virtual, portaria, malotes, cópias de cheques e empenhos.','archived',NULL,'2026-11-09 09:00:00'),
('erp','0.4.0','Operacional, avisos e relatórios','Por que subiu: O dia a dia do condomínio entrou no ERP.

O que mudou:
- Manutenções, ocorrências, reservas, mudanças, seguros e contratos.
- Painéis do condomínio e da unidade e dashboard com alertas reais.
- Fila de avisos por e-mail, comunicados, importações de extrato e planilhas e NF-e em XML.
- Relatórios de cobrança, gerenciais e cadastrais, gráficos e configurações por condomínio.
- Assembleia com votação e ata, acesso de imobiliárias e convite do morador.
- Revisões de segurança em cada parte (escopo por condomínio, CSRF, dados mascarados).','archived',NULL,'2026-11-10 09:00:00'),
('erp','0.5.0','Contabilidade e Banco Inter','Por que subiu: Os relatórios contábeis ficaram completos e entrou o primeiro banco real, no ambiente de teste.

O que mudou:
- Banco Inter como primeiro banco de cobrança (boleto com Pix), só no sandbox.
- Balancete anual, Livro Razão, Saldos de Contas, DRE e Balanço Patrimonial.
- Prestação de contas mensal e anual, com publicação congelada e previsto x realizado.
- Cadastro rápido de unidades e Central de Ajuda com um artigo para cada tela.
- Visão geral única do condomínio e dashboard todo com dados reais.','archived',NULL,'2026-11-11 09:00:00'),
('erp','0.6.0','Conferências e ações em lote','Por que subiu: Melhoria para a equipe ganhar tempo: conferir e corrigir muita coisa de uma vez.

O que mudou:
- Baixa, estorno, prorrogação, reclassificação e cancelamento de contas em lote, sempre com prévia e motivo.
- Conferências antes de fechar o mês, do faturamento, das despesas e do cadastro.
- Previsão de caixa, proposta de orçamento e simulação da taxa condominial.
- Fechamento de vários condomínios de uma vez e dezenas de resumos somente leitura.
- Honorários da Connect por condomínio e pedido da nota fiscal de serviço.','archived',NULL,'2026-11-14 09:00:00'),
('erp','0.7.0','Revisão de 15/11','Por que subiu: Rodada de ajustes pedidos pelo Djalma depois de testar o sistema.

O que mudou:
- Toda ocorrência vira chamado do Help Desk, na mesma hora.
- Atendimento do chamado no ERP igual ao do Help Desk.
- Quadro "Sobre esta tela" no topo das páginas.
- Busca do CNPJ na Receita, fechamento na ordem dos meses e download em PDF, Excel e CSV.
- Janelas do próprio sistema no lugar dos avisos do navegador.
- Carta de cobrança impressa e extrato do Inter buscado pela API.','archived',NULL,'2026-11-15 09:00:00'),
('erp','0.8.0','Pronto para a hospedagem','Por que subiu: Preparação para a produção em connectcondominios.com.br.

O que mudou:
- Rotinas da hospedagem (cron), monitoramento, backup com teste de restauração e faxina diária.
- Revisão de segurança completa: CSRF em todo formulário, IDOR, XSS, cabeçalhos e sessão.
- LGPD: relatório dos dados de uma pessoa, anonimização e registro das operações.
- Documentos dos prédios preparados para o OneDrive e instalação limpa do banco.
- Menu novo com Agenda, Portaria e Leituras.','archived',NULL,'2026-11-17 09:00:00'),
('erp','0.9.0','Meu Dia, SAC e equipe','Por que subiu: Muitas melhorias pedidas entre 20 e 28/11 antes de fechar a primeira versão.

O que mudou:
- Boleto único por responsável e morador recebendo só cinco tipos de e-mail.
- Meu Dia de cada pessoa, Help Desk virando SAC e protocolo SAC/OCO com a data do dia.
- CND nunca com débito, formas de rateio da fatura e acordo sem reabrir mês fechado.
- Relatórios em folha A4, prestação de contas em retrato e campos padrão em todos os formulários.
- Papéis simplificados (Administrador global, Gerente, Financeiro, Operador, Atendente) e gestão da equipe pelo ERP.
- Checklist de chegada em quadro de equipe e Minha empresa (financeiro da própria Connect).
- Nome exibido "ERP Connect Condomínios".','archived',NULL,'2026-11-28 09:00:00'),
('erp','1.0.0','Primeira versão oficial','Por que subiu: A partir daqui o ERP passa a ter número de versão: melhoria sobe o segundo número (1.1.0) e correção sobe o terceiro (1.1.1).

O que mudou:
- Versão do sistema no canto de baixo, à direita, de cada tela.
- Logo da Connect maior e menu lateral um pouco mais largo.
- Filtros de um campo só (mês, ano, data) na mesma linha do botão.
- Passeio automático de teste com uma conta de cada papel em todos os sistemas.','archived',NULL,'2026-11-29 09:00:00'),
('erp','1.1.0','E-mail Connect','Por que subiu: Melhoria: a equipe ganhou o webmail da Connect, ligado ao alternador de sistemas.

O que mudou:
- Webmail em email.connectcondominios.com.br, com o visual da Connect e verificação em duas etapas.
- Novo sistema no alternador "Ambientes Connect".','archived',NULL,'2026-11-29 11:00:00'),
('erp','1.2.0','Ponto: código à vista e ajuste','Por que subiu: Melhoria no controle de ponto dos funcionários.

O que mudou:
- O código de ativação do app Ponto fica à vista na linha da pessoa até ser usado, sem ir por e-mail.
- O gestor ajusta a batida no espelho (incluir, corrigir ou desconsiderar), sempre com motivo e guardando a original.','archived',NULL,'2026-11-29 13:00:00'),
('erp','1.3.0','Vistoria em quadro','Por que subiu: Melhoria: a vistoria ficou igual ao checklist de chegada.

O que mudou:
- Vistoria em quadro com seis situações num menu, ficha ao lado e conversa por item.
- Equipe por item, com a tarefa de cada pessoa no Meu Dia.
- Problemas da vistoria seguem até ficarem Resolvidos.','archived',NULL,'2026-11-29 15:00:00'),
('erp','1.4.0','Melhorias do lançamento','Por que subiu: Melhoria: primeiros itens da lista de melhorias do lançamento.

O que mudou:
- Contas fixas do condomínio (água, luz, gás) num item do checklist de chegada, com as datas já marcadas.
- Reenviar boas-vindas e chamar no WhatsApp direto da lista de usuários.
- Cora fora das telas (a cobrança é só pelo Banco Inter).
- Conta 2.92 dos acordos no plano de contas padrão.','archived',NULL,'2026-11-29 17:00:00'),
('erp','1.5.0','Modo de teste no Studio','Por que subiu: Melhoria: ligar e desligar o modo de teste sem mexer no arquivo .env.

O que mudou:
- Aba Modo de teste nas Configurações do Studio para e-mails, fila, push e nota fiscal.
- Em teste, todo e-mail enviado pelo sistema vai para a caixa de teste, inclusive criação de conta e boas-vindas.','archived',NULL,'2026-11-29 19:00:00'),
('web','1.0.0','Site da Connect','Por que subiu: Primeira versão do site da Connect Condomínios.

O que mudou:
- Páginas da empresa, artigos e pedido de proposta.
- Verificação pública dos documentos emitidos para as unidades.
- Link público da prestação de contas para os moradores.','archived',NULL,'2026-11-17 09:00:00'),
('web','1.1.0','LGPD e Google','Por que subiu: Melhoria para cumprir a LGPD e o Código de Defesa do Consumidor e aparecer melhor no Google.

O que mudou:
- Banner de cookies com opção de recusar; nenhum rastreador antes do aceite.
- Aceite da política na proposta, dados da empresa e textos com versão.
- sitemap.xml e dados da empresa para o Google.
- Balão de atendimento do SAC e paginação com endereço amigável (/p/2).','archived',NULL,'2026-11-20 09:00:00'),
('web','1.2.0','Visual novo da home','Por que subiu: Melhoria no visual do site.

O que mudou:
- Três ilustrações próprias da Connect (prestação de contas, assembleias e chamados).
- Celulares inclinados em leque na página inicial.
- Revisão geral de links e formulários antes da produção.','archived',NULL,'2026-11-23 09:00:00'),
('web','1.3.0','Páginas vindas do Studio','Por que subiu: Melhoria: o que se escreve no Studio aparece direto no site.

O que mudou:
- Páginas do Studio abrem no site.
- Política de privacidade e termos vêm do Studio, com a versão aceita guardada e histórico.
- Quem está online no SAC aparece no balão pelo app do SAC.','archived',NULL,'2026-11-29 09:00:00'),
('app','1.0.0','App do morador no navegador','Por que subiu: Primeira versão do app do morador que abre no navegador (www.connect.lab/app).

O que mudou:
- Entrada só para quem foi convidado e tem vínculo com a unidade.
- Funções ligadas por condomínio: boletos, reservas, encomendas, comunicados e assembleia.
- Verificação em duas etapas opcional para o morador.','archived',NULL,'2026-11-14 09:00:00'),
('app','1.1.0','Revisão e segurança','Por que subiu: Melhoria depois da revisão de 15/11 e da revisão de segurança.

O que mudou:
- Início com botões, notificações e "Resolva por aqui".
- Janelas do próprio sistema no lugar dos avisos do navegador.
- Morador só vê a própria unidade e o próprio condomínio; textos sempre escapados.','archived',NULL,'2026-11-17 09:00:00'),
('app','1.2.0','Chamados, CND e e-mails','Por que subiu: Melhoria nas regras do morador.

O que mudou:
- Toda ocorrência aberta pelo morador é um chamado do SAC.
- Morador avisado no sininho a cada resposta da equipe no chamado.
- CND só por pedido à administradora, nunca com débito.
- Morador recebe só cinco tipos de e-mail.','archived',NULL,'2026-11-22 09:00:00'),
('app','1.3.0','Login novo e quem vê o quê','Por que subiu: Melhoria no acesso.

O que mudou:
- Login no mesmo estilo do ERP, com foto do prédio e dicas de segurança.
- Proprietário vê tudo da unidade; inquilino vê só as contas que ele paga.','archived',NULL,'2026-11-27 09:00:00'),
('app','1.4.0','Foto do perfil','Por que subiu: Melhoria visual.

O que mudou:
- Foto da pessoa no lugar das iniciais.
- Artigos com prints do app na Central de Ajuda.','archived',NULL,'2026-11-29 09:00:00'),
('morador','1.0.0','App do morador no celular','Por que subiu: Primeira versão do app nativo do morador para iPhone e Android.

O que mudou:
- Mesmas funções do app do navegador, pela mesma API.
- Entrada segura com token guardado só no aparelho.','archived',NULL,'2026-11-14 09:00:00'),
('morador','1.1.0','Primeiros passos e chamados','Por que subiu: Melhoria depois da revisão de 15/11.

O que mudou:
- Esqueci a senha, boas-vindas com foto e dicas de uso.
- Chamados com conversa e registro de ocorrência.
- Moradores da unidade, com bloqueio e cadastro de inquilino.
- Puxar a tela para atualizar.','archived',NULL,'2026-11-17 09:00:00'),
('morador','1.2.0','Avisos e CND','Por que subiu: Melhoria nas regras do morador.

O que mudou:
- Aviso no celular (push) a cada resposta da equipe no chamado.
- CND só por pedido à administradora, nunca com débito.','archived',NULL,'2026-11-22 09:00:00'),
('morador','1.3.0','Login novo e quem vê o quê','Por que subiu: Melhoria no acesso, igual ao app do navegador.

O que mudou:
- Login no estilo do ERP, com foto do prédio e dicas de segurança.
- Proprietário vê tudo da unidade; inquilino vê só as contas que ele paga.','archived',NULL,'2026-11-27 09:00:00'),
('morador','1.4.0','Barra de abas nova','Por que subiu: Melhoria visual igual nos seis apps.

O que mudou:
- Barra de abas flutuante, que encolhe ao rolar a tela.
- Foto do perfil no lugar das iniciais.','archived',NULL,'2026-11-29 09:00:00'),
('studio','3.0.0','Base do Organic Code','Por que subiu: O Studio veio do Organic Code já na versão 3 e virou o painel de conteúdo da Connect.

O que mudou:
- Páginas, artigos, usuários, permissões, logs e versões.','archived',NULL,'2026-11-07 09:00:00'),
('studio','3.1.0','Moldura do ERP','Por que subiu: Melhoria para o Studio ficar com a mesma cara do ERP.

O que mudou:
- Studio em endereço próprio, com a moldura do ERP.
- Modelos de e-mail no ambiente de envio.
- Artigos da Central de Ajuda com prints marcados.','archived',NULL,'2026-11-11 09:00:00'),
('studio','3.2.0','Segurança','Por que subiu: Melhoria de segurança antes da produção.

O que mudou:
- Janelas do próprio sistema no lugar dos avisos do navegador.
- Texto do Studio limpo antes de ir para o site e para a Central de Ajuda.
- Todo formulário confere a proteção contra envio falso (CSRF).','archived',NULL,'2026-11-17 09:00:00'),
('studio','3.3.0','Configuração geral e visual Moves OS','Por que subiu: Melhoria: tudo do sistema configurado numa tela só.

O que mudou:
- Configuração geral com a senha do e-mail cifrada, AWS SES e e-mail de teste.
- Moves Editor no lugar do editor antigo.
- Visual do Moves OS: menu quase preto e destaque rosa e roxo.','archived',NULL,'2026-11-21 09:00:00'),
('studio','3.4.0','Alternador e propostas','Por que subiu: Melhoria na navegação.

O que mudou:
- Botão único "Ambientes Connect" para trocar de sistema.
- Menu lateral mantém a rolagem entre as páginas.
- Sininho só com o que importa.','archived',NULL,'2026-11-22 09:00:00'),
('studio','3.5.0','Site, versões e foto do perfil','Por que subiu: Melhoria: o Studio passou a alimentar o site e a guardar o histórico de todos os sistemas.

O que mudou:
- Páginas, política e termos do Studio abrem no site, com versão aceita.
- Sugestão de pessoa e e-mail ao digitar e foto no lugar das iniciais.
- Reenviar boas-vindas e chamar no WhatsApp na lista de usuários.
- Aba Modo de teste nas Configurações, sem mexer no .env.
- Ícone real de cada sistema no alternador e logo maior.
- Versões com o histórico do ERP, do site, do SAC e dos sete apps.','archived',NULL,'2026-11-29 09:00:00'),
('support','1.0.0','Help Desk','Por que subiu: Primeira versão do atendimento da Connect.

O que mudou:
- Help Desk e Central de Suporte com tema próprio.
- Todo chamado na mesma fila, com condomínio, unidade e solicitante.','archived',NULL,'2026-11-09 09:00:00'),
('support','1.1.0','Ligado ao ERP','Por que subiu: Melhoria: ERP, Help Desk e Studio passaram a conversar.

O que mudou:
- Conversa do chamado no ERP, avisos nos dois sentidos e sininho compartilhado.
- Central de Ajuda dentro do ERP e do Help Desk.','archived',NULL,'2026-11-11 09:00:00'),
('support','1.2.0','Ocorrência é chamado','Por que subiu: Melhoria na regra do atendimento.

O que mudou:
- Toda ocorrência nasce como chamado, e a situação segue o chamado.
- Atendimento igual no ERP e no Help Desk (triagem, cronômetro, nota interna).
- Janelas do próprio sistema e revisão contra XSS.','archived',NULL,'2026-11-15 09:00:00'),
('support','1.3.0','Help Desk vira SAC','Por que subiu: Melhoria e nome novo.

O que mudou:
- Help Desk passa a se chamar SAC.
- Balão do atendimento no site com quem está online, WhatsApp e horário.
- Protocolo SAC (chamado) e OCO (ocorrência) com a data e a sequência do dia.
- Alternador único de sistemas e menu que mantém a rolagem.','archived',NULL,'2026-11-22 09:00:00'),
('support','1.4.0','Central de Ajuda completa','Por que subiu: Melhoria no atendimento e na ajuda.

O que mudou:
- Esqueci a senha na mesma moldura do login.
- Sugestão de pessoa ao digitar e foto no lugar das iniciais.
- Central de Ajuda aberta, com escolha do sistema antes dos assuntos.','archived',NULL,'2026-11-29 09:00:00'),
('meudia','1.0.0','App Meu Dia','Por que subiu: Primeira versão do app da agenda da equipe para iPhone e Android.

O que mudou:
- Hoje, com as tarefas atrasadas em vermelho, e Semana.
- Nova tarefa para mim ou para a equipe.','archived',NULL,'2026-11-26 09:00:00'),
('meudia','1.1.0','Vistoria pelo celular','Por que subiu: Melhoria para fazer a visita ao prédio pelo app.

O que mudou:
- Painel da visita com chamados, documentos e vencimentos do prédio.
- Vistoria inteira pelo celular, com check-in pela localização.
- Topo com "N de M feitos" e o próximo compromisso.','archived',NULL,'2026-11-27 09:00:00'),
('meudia','1.2.0','Face ID e sem internet','Por que subiu: Melhoria de uso no dia a dia.

O que mudou:
- Abrir com Face ID ou digital (opcional).
- Adiar compromisso para outro dia e hora.
- Hoje e Semana funcionam sem internet com a última cópia.','archived',NULL,'2026-11-27 11:00:00'),
('meudia','1.3.0','Fotos e mapas','Por que subiu: Melhoria na vistoria pelo app.

O que mudou:
- Ver, remover fotos e cancelar a vistoria pelo app.
- Abrir a última vistoria concluída e o caminho até o prédio no mapa.
- Repetir um compromisso em outro dia.','archived',NULL,'2026-11-27 13:00:00'),
('meudia','1.4.0','Tarefas que se repetem','Por que subiu: Melhoria na agenda.

O que mudou:
- Tarefas que se repetem e visitas da quinzena.
- Ícone novo e cor azul.','archived',NULL,'2026-11-28 09:00:00'),
('meudia','1.5.0','Contas e trabalho em equipe','Por que subiu: Melhoria para o financeiro e para o trabalho em equipe.

O que mudou:
- Repetir simplificado: todo dia, de 15 em 15 ou de 30 em 30 dias.
- Contas da semana no Meu Dia de quem cuida delas.
- Tarefa de cada pessoa da equipe no checklist de chegada e na vistoria.
- Barra de abas flutuante e foto do perfil.','archived',NULL,'2026-11-29 09:00:00'),
('sac','1.0.0','App do SAC','Por que subiu: Primeira versão do app de atendimento da equipe.

O que mudou:
- Fila com os atrasados em vermelho, conversa, assumir, responder e resolver.','archived',NULL,'2026-11-26 09:00:00'),
('sac','1.1.0','Visual e novo chamado','Por que subiu: Melhoria no visual e nas abas.

O que mudou:
- Cinza-claro e dourado, abas Fila, Novo, Buscar e Perfil.
- Abrir chamado novo pelo app.','archived',NULL,'2026-11-27 09:00:00'),
('sac','1.2.0','Fotos e online','Por que subiu: Melhoria no atendimento.

O que mudou:
- Fotos e anexos na resposta e no chamado novo.
- Ficar online no balão do site pelo app.','archived',NULL,'2026-11-27 11:00:00'),
('sac','1.3.0','Filtro e carregar mais','Por que subiu: Melhoria para quem atende muitos prédios.

O que mudou:
- Filtro por condomínio na fila.
- "Carregar mais" na fila e na busca, e abas Meus e Sem responsável.','archived',NULL,'2026-11-27 13:00:00'),
('sac','1.4.0','Ícone novo e barra de abas','Por que subiu: Melhoria visual igual nos apps.

O que mudou:
- Ícone novo (fone dourado) e abertura animada padrão.
- Barra de abas flutuante e fotos enviadas do jeito novo.','archived',NULL,'2026-11-29 09:00:00'),
('leituras','1.0.0','App Leituras','Por que subiu: Primeira versão do app de leitura de água, gás e energia.

O que mudou:
- Prédio pela localização, foto do relógio e leitura dos números no celular.
- Conferência antes de enviar e leitura vai direto para o ERP.','archived',NULL,'2026-11-28 09:00:00'),
('leituras','1.1.0','Abertura e barra de abas','Por que subiu: Melhoria visual igual nos apps.

O que mudou:
- Abertura animada padrão.
- Barra de abas flutuante e fotos enviadas do jeito novo.','archived',NULL,'2026-11-29 09:00:00'),
('portaria','1.0.0','App Portaria','Por que subiu: Primeira versão do app da portaria, no celular e no tablet do balcão.

O que mudou:
- Tablet ativado por código no ERP e porteiro com PIN, sem conta no ERP.
- Visitantes, entradas, encomendas e retirada.','archived',NULL,'2026-11-28 09:00:00'),
('portaria','1.1.0','Abertura e barra de abas','Por que subiu: Melhoria visual igual nos apps.

O que mudou:
- Abertura animada padrão.
- Barra de abas flutuante.','archived',NULL,'2026-11-29 09:00:00'),
('ponto','1.0.0','App Ponto','Por que subiu: Primeira versão do ponto dos funcionários dos condomínios e da equipe da Connect.

O que mudou:
- Bater ponto só no local de trabalho (GPS do prédio), com Face ID ou digital do celular.
- Sem internet, guarda e envia depois.','archived',NULL,'2026-11-28 09:00:00'),
('ponto','1.0.1','Correção da abertura','Por que subiu: Correção: o app abria com tela vermelha no Expo Go.

O que mudou:
- Arquivo da abertura que faltava foi colocado.
- O teste automático agora confere os arquivos dos seis apps.','archived',NULL,'2026-11-29 09:00:00'),
('ponto','1.1.0','Código à vista e ajuste','Por que subiu: Melhoria pedida depois do primeiro teste.

O que mudou:
- Código de ativação à vista no ERP até ser usado.
- Ajuste da batida pelo gestor, sempre com motivo.
- Porta própria no teste do Mac, sem bater com a Portaria.
- Abertura animada padrão e barra de abas flutuante.','archived',NULL,'2026-11-29 11:00:00'),
('webmail','1.0.0','E-mail Connect','Por que subiu: Primeira versão do webmail da equipe.

O que mudou:
- Roundcube em email.connectcondominios.com.br, com o visual da Connect.
- Entrada só com o usuário e verificação em duas etapas obrigatória.','archived',NULL,'2026-11-29 09:00:00'),
('talk','1.0.0','Ligação com o ERP','Por que subiu: O Connect Talk (WhatsApp) passou a falar com o ERP.

O que mudou:
- Token de serviço ligado a um usuário de integração, com as permissões dele.','archived',NULL,'2026-11-15 09:00:00'),
('talk','1.1.0','Talk no Raspberry Pi','Por que subiu: Mudança de lugar: o Talk inteiro voltou a ser um projeto separado, no Raspberry Pi do escritório.

O que mudou:
- WhatsApp no Raspberry Pi, com acesso seguro pela internet.
- Segunda via do boleto pelo WhatsApp.
- Dados do Talk entram no relatório e na anonimização da LGPD.','archived',NULL,'2026-11-18 09:00:00'),
('talk','1.2.0','Consultas e chamados','Por que subiu: Melhoria na integração com o ERP.

O que mudou:
- Token com escopos, validade e limite, criado na tela Integrações.
- Consultas em nome do morador e dados dos condomínios.
- Conversa dos chamados nos dois sentidos e protocolo SAC/OCO.','archived',NULL,'2026-11-22 09:00:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

-- Uma versão atual por produto: a última do histórico (ou uma maior publicada à mão depois).
UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.3.0', 'current', 'archived') WHERE product = 'web' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'web' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'app' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'app' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'morador' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'morador' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '3.5.0', 'current', 'archived') WHERE product = 'studio' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'studio' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'support' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'support' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.5.0', 'current', 'archived') WHERE product = 'meudia' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'meudia' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.4.0', 'current', 'archived') WHERE product = 'sac' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'sac' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.1.0', 'current', 'archived') WHERE product = 'leituras' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'leituras' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.1.0', 'current', 'archived') WHERE product = 'portaria' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'portaria' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.1.0', 'current', 'archived') WHERE product = 'ponto' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'ponto' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.0.0', 'current', 'archived') WHERE product = 'webmail' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'webmail' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
UPDATE movesos_versions SET status = IF(version = '1.2.0', 'current', 'archived') WHERE product = 'talk' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'talk' AND created_by IS NOT NULL AND published_at > '2026-11-29 22:00:00') manual);
