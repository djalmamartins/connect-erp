-- Política de Privacidade e Termos de Uso passam a vir do Studio (ADR 0712).
-- 1. pages.legal_version: versão que os moradores e os pedidos de proposta aceitam (só muda com "mudança importante").
-- 2. legal_document_versions: cópia de cada texto que esteve no ar, para provar o que cada pessoa aceitou.
-- 3. O texto antigo do Studio (o genérico que veio do site anterior) fica guardado como rascunho
--    "... (texto antigo do Studio)"; no lugar dele entra o texto de 20/11/2026 que o site já mostrava (ADR 0604).
--    A versão continua 2026-11-20: o texto é o mesmo que todos já aceitaram, então ninguém precisa aceitar de novo.
-- Só mexe na página que ainda não tem legal_version (nada editado depois desta migration muda). Idempotente.
ALTER TABLE `pages`
  ADD COLUMN IF NOT EXISTS `legal_version` char(10) DEFAULT NULL COMMENT 'AAAA-MM-DD aceita (só política e termos, ADR 0712)' AFTER `status`;

CREATE TABLE IF NOT EXISTS `legal_document_versions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `document_key` varchar(20) NOT NULL COMMENT 'privacy|terms',
  `page_id` int unsigned DEFAULT NULL,
  `version` char(10) NOT NULL COMMENT 'AAAA-MM-DD',
  `title` varchar(255) NOT NULL,
  `content` mediumtext NOT NULL,
  `content_sha256` char(64) NOT NULL,
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_legal_document_versions_document` (`document_key`, `id`),
  KEY `idx_legal_document_versions_version` (`document_key`, `version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Textos legais que estiveram no ar (ADR 0712)';

-- Política de Privacidade
SET @privacy_text = '<p>Esta política explica, em linguagem simples, quais dados pessoais a {{empresa}} trata, para quê, por quanto tempo, com quem compartilha e como você exerce seus direitos, conforme a Lei Geral de Proteção de Dados (Lei 13.709/2018, LGPD).</p>

<h2 id="quem-somos">1. Quem somos</h2>
{{identificacao}}
<p>A {{empresa}} é uma administradora de condomínios. Ela decide sobre os dados do site, dos pedidos de proposta e da própria equipe (é a <strong>controladora</strong>). Nos dados dos condomínios que administra (moradores, unidades, cobrança, portaria, assembleias), quem decide é o condomínio, representado pelo síndico, e a {{empresa}} trata esses dados em nome dele (é a <strong>operadora</strong>), conforme o contrato de administração.</p>

<h2 id="dados">2. Quais dados tratamos e para quê</h2>
<ul>
    <li><strong>Pedido de proposta no site:</strong> nome, e-mail, WhatsApp, condomínio, número de unidades, sua função e a mensagem. Para responder ao pedido e preparar a proposta.</li>
    <li><strong>Novidades e conteúdos:</strong> nome e e-mail ou WhatsApp, só se você marcar a opção. Você pode cancelar quando quiser.</li>
    <li><strong>Cadastro no condomínio:</strong> nome, CPF ou CNPJ, e-mail, telefone, unidade e endereço de cobrança de proprietários, inquilinos, moradores e responsáveis financeiros. Para administrar o condomínio, emitir e cobrar a taxa condominial e enviar avisos.</li>
    <li><strong>Cobrança:</strong> valores, boletos, Pix e histórico de pagamento. Para emitir, receber, cobrar atrasos e prestar contas ao condomínio.</li>
    <li><strong>Portaria e visitas:</strong> nome, documento, telefone, placa e horário de entrada e saída de visitantes e prestadores. Para a segurança do condomínio.</li>
    <li><strong>Assembleias e conselho:</strong> nome, presença e votos. Para convocar, registrar e lavrar a ata.</li>
    <li><strong>Aplicativo e portal do morador:</strong> e-mail, senha (guardada só como código irreversível), foto de perfil opcional, aparelho e verificação em duas etapas. Para dar acesso aos boletos, reservas, chamados e documentos.</li>
    <li><strong>Chamados e atendimento:</strong> nome, contato, mensagens e anexos que você envia. Para atender pedidos e ocorrências.</li>
    <li><strong>Segurança:</strong> endereço IP, navegador, data e ação feita no sistema. Para evitar fraude e provar quem fez o quê.</li>
</ul>
<p>Pedimos só o que é necessário para cada finalidade. Campos opcionais são marcados como opcionais.</p>

<h2 id="bases">3. Bases legais (LGPD, art. 7º)</h2>
<ul>
    <li><strong>Contrato e procedimentos antes dele</strong> (inciso V): proposta, administração do condomínio, aplicativo, cobrança e atendimento.</li>
    <li><strong>Obrigação legal</strong> (inciso II): guarda contábil e fiscal, registros de acesso (Marco Civil da Internet, art. 15), convenção e Código Civil.</li>
    <li><strong>Exercício regular de direitos</strong> (inciso VI) e <strong>proteção do crédito</strong> (inciso X): cobrança de taxas em atraso.</li>
    <li><strong>Legítimo interesse</strong> (inciso IX): segurança da portaria e do sistema, sempre dentro do que você pode esperar.</li>
    <li><strong>Consentimento</strong> (inciso I): novidades e conteúdos, e cookies opcionais. Você pode retirar a qualquer momento, sem prejuízo do que já foi feito.</li>
</ul>

<h2 id="prazos">4. Por quanto tempo guardamos</h2>
<ul>
    <li>Pedido de proposta que não virou contrato: até 2 anos depois do último contato.</li>
    <li>Cadastro no condomínio: enquanto houver vínculo com a unidade. Depois, o necessário para a contabilidade e a cobrança (em regra, 5 anos), e o restante é anonimizado.</li>
    <li>Cobrança e prestação de contas: 5 anos após o pagamento, ou mais se houver ação judicial.</li>
    <li>Atas e presença em assembleia: permanente, porque são documentos do condomínio.</li>
    <li>Registros de acesso ao sistema: no mínimo 6 meses (Marco Civil da Internet).</li>
    <li>Conta do aplicativo: enquanto existir. Ao excluir a conta, a foto e o perfil são apagados.</li>
    <li>Registro dos seus aceites e consentimentos: enquanto valerem e mais 5 anos, para provar o que foi aceito.</li>
</ul>

<h2 id="compartilhamento">5. Com quem compartilhamos</h2>
<p>Só com quem precisa para o serviço funcionar, com contrato e dever de sigilo:</p>
<ul>
    <li>hospedagem do sistema e armazenamento de arquivos e cópias de segurança (cifradas);</li>
    <li>bancos que registram boletos e Pix (nome, CPF ou CNPJ, endereço e valor do pagador);</li>
    <li>serviço de envio de e-mail e o WhatsApp, para entregar avisos e atender;</li>
    <li>o próprio condomínio (síndico e conselho), dentro das funções deles;</li>
    <li>autoridades, quando a lei ou um juiz exigir.</li>
</ul>
<p>Alguns desses serviços podem guardar dados fora do Brasil. Nesses casos, usamos fornecedores que oferecem as garantias exigidas pela LGPD (art. 33). Não vendemos dados pessoais.</p>

<h2 id="cookies">6. Cookies</h2>
<p>Cookies são pequenos arquivos que o site grava no seu navegador.</p>
<ul>
    <li><strong>Necessários</strong> (sempre ligados): mantêm a sua sessão, protegem os formulários, lembram a sua escolha sobre cookies e fazem a contagem de visitas do próprio site (um cookie de um dia que só soma visitantes, sem identificar você e sem enviar nada a terceiros).</li>
    <li><strong>Opcionais</strong> (desligados até você aceitar): {{cookies-opcionais}}.</li>
</ul>
<p>Você pode mudar a sua escolha a qualquer momento pelo link <a href="#cookies">Cookies</a>, no rodapé.</p>

<h2 id="direitos">7. Seus direitos (LGPD, art. 18)</h2>
<p>Você pode pedir: confirmação de que tratamos seus dados; acesso a eles; correção; anonimização, bloqueio ou eliminação do que for desnecessário; portabilidade; informação sobre com quem compartilhamos; eliminação dos dados tratados com consentimento; e revisão de decisões automatizadas. Também pode retirar o consentimento.</p>
<p>Peça pelo canal do encarregado (seção 1). Para proteger você, podemos pedir que confirme a sua identidade. Respondemos em até 15 dias. Alguns dados não podem ser apagados enquanto a lei exigir a guarda (por exemplo, a contabilidade do condomínio); nesse caso explicamos o motivo.</p>
<p>Se não ficar satisfeito, você pode reclamar à Autoridade Nacional de Proteção de Dados (ANPD), em <a href="https://www.gov.br/anpd" target="_blank" rel="noopener noreferrer">gov.br/anpd</a>.</p>

<h2 id="criancas">8. Crianças e adolescentes</h2>
<p>O aplicativo e o portal são para maiores de 18 anos. Dados de crianças e adolescentes que moram no condomínio só são cadastrados pelo pai, mãe ou responsável legal, e só o necessário para a vida no condomínio (por exemplo, identificar quem mora na unidade). Não fazemos propaganda para crianças nem usamos esses dados para outra finalidade (LGPD, art. 14).</p>

<h2 id="seguranca">9. Segurança e incidentes</h2>
<p>Usamos conexão cifrada, senhas guardadas de forma irreversível, verificação em duas etapas, controle de acesso por condomínio, registro de quem faz o quê e cópias de segurança cifradas. Se acontecer um incidente com risco ou dano relevante para você, avisaremos a ANPD e as pessoas afetadas no prazo legal.</p>

<h2 id="mudancas">10. Mudanças nesta política</h2>
<p>Quando esta política mudar de forma importante, avisaremos no site e no aplicativo e, quando necessário, pediremos um novo aceite.</p>
';
SET @privacy_backup = (SELECT COUNT(*) FROM `pages` WHERE `uri` = 'politica-de-privacidade-texto-antigo');
SET @privacy_page = (SELECT `id` FROM `pages` WHERE `uri` = 'politica-de-privacidade' ORDER BY `id` LIMIT 1);
INSERT INTO `pages` (`author`, `title`, `uri`, `content`, `status`, `post_at`)
SELECT `author`, CONCAT(`title`, ' (texto antigo do Studio)'), 'politica-de-privacidade-texto-antigo', `content`, 'draft', NOW()
FROM `pages` WHERE `id` = @privacy_page AND `legal_version` IS NULL AND @privacy_backup = 0 AND SHA2(`content`, 256) <> SHA2(@privacy_text, 256) AND TRIM(`content`) <> '';
UPDATE `pages` SET `title` = 'Política de Privacidade', `content` = @privacy_text, `legal_version` = '2026-11-20', `status` = 'post',
  `post_at` = IF(`post_at` IS NULL OR `post_at` > NOW(), NOW(), `post_at`), `deleted_at` = NULL
WHERE `id` = @privacy_page AND `legal_version` IS NULL;
INSERT INTO `pages` (`author`, `title`, `uri`, `content`, `status`, `legal_version`, `post_at`)
SELECT NULL, 'Política de Privacidade', 'politica-de-privacidade', @privacy_text, 'post', '2026-11-20', NOW() FROM DUAL WHERE @privacy_page IS NULL;
INSERT INTO `legal_document_versions` (`document_key`, `page_id`, `version`, `title`, `content`, `content_sha256`)
SELECT 'privacy', `id`, `legal_version`, `title`, `content`, SHA2(`content`, 256) FROM `pages`
WHERE `uri` = 'politica-de-privacidade' AND `legal_version` = '2026-11-20'
  AND NOT EXISTS (SELECT 1 FROM `legal_document_versions` WHERE `document_key` = 'privacy')
ORDER BY `id` LIMIT 1;

-- Termos de Uso
SET @terms_text = '<p>Estes termos valem para o site, o sistema de gestão (ERP), o portal e o aplicativo do morador da {{empresa}}. Ao criar a sua conta ou continuar usando o sistema, você declara que leu e aceita estes termos e a <a href="/politica-de-privacidade">Política de Privacidade</a>.</p>

<h2 id="quem-somos">1. Quem somos</h2>
{{identificacao}}

<h2 id="servico">2. O que é o serviço</h2>
<p>A {{empresa}} administra condomínios. O sistema permite à equipe da administradora, ao síndico, ao conselho e aos moradores consultar boletos e prestação de contas, fazer reservas, abrir chamados, receber avisos e documentos do condomínio. O site é institucional e recebe pedidos de proposta; nenhum serviço é vendido ou cobrado pelo site.</p>
<p>O uso do aplicativo e do portal não tem custo para o morador. Os boletos mostrados são do condomínio, com os valores, multa e juros aprovados por ele.</p>

<h2 id="conta">3. Sua conta</h2>
<ul>
    <li>A conta é pessoal e só é criada por convite do condomínio ou da administradora, para maiores de 18 anos.</li>
    <li>Guarde a sua senha e, se puder, ligue a verificação em duas etapas. Avise-nos logo se suspeitar de uso indevido.</li>
    <li>Você só vê os dados da sua unidade e do seu condomínio, conforme o seu papel (proprietário, inquilino, morador ou responsável financeiro).</li>
</ul>

<h2 id="uso">4. Uso permitido</h2>
<p>Use o sistema para os fins do condomínio. Não é permitido: tentar acessar dados de outras unidades ou condomínios, enviar conteúdo ilegal, ofensivo ou de terceiros sem autorização, enviar vírus ou atrapalhar o funcionamento do sistema. Nesses casos, o acesso pode ser suspenso, com aviso e direito de explicação, sem prejuízo de outras medidas legais.</p>

<h2 id="conteudo">5. O que você envia</h2>
<p>Mensagens, fotos e anexos enviados em chamados e ocorrências são usados para atender o seu pedido e ficam no registro do atendimento do condomínio. Envie só o necessário e não envie dados de outras pessoas sem motivo.</p>

<h2 id="disponibilidade">6. Disponibilidade</h2>
<p>Trabalhamos para manter o sistema disponível e seguro, com cópias de segurança. Podem ocorrer interrupções para manutenção ou por falhas de terceiros (internet, hospedagem, bancos). Avisamos as manutenções programadas sempre que possível.</p>

<h2 id="responsabilidade">7. Responsabilidades</h2>
<p>A {{empresa}} responde pelos serviços que presta, na forma da lei. As decisões do condomínio (valores, regras, aprovação de contas) são do condomínio, tomadas pelo síndico e pela assembleia.</p>

<h2 id="mudancas">8. Mudanças nestes termos</h2>
<p>Quando estes termos mudarem de forma importante, avisaremos e pediremos um novo aceite na sua próxima entrada no sistema.</p>

<h2 id="foro">9. Lei e foro</h2>
<p>Vale a lei brasileira. Se você for consumidor, pode buscar seus direitos no foro do seu domicílio (Código de Defesa do Consumidor, art. 101).</p>
';
SET @terms_backup = (SELECT COUNT(*) FROM `pages` WHERE `uri` = 'termos-de-uso-texto-antigo');
SET @terms_page = (SELECT `id` FROM `pages` WHERE `uri` = 'termos-de-uso' ORDER BY `id` LIMIT 1);
INSERT INTO `pages` (`author`, `title`, `uri`, `content`, `status`, `post_at`)
SELECT `author`, CONCAT(`title`, ' (texto antigo do Studio)'), 'termos-de-uso-texto-antigo', `content`, 'draft', NOW()
FROM `pages` WHERE `id` = @terms_page AND `legal_version` IS NULL AND @terms_backup = 0 AND SHA2(`content`, 256) <> SHA2(@terms_text, 256) AND TRIM(`content`) <> '';
UPDATE `pages` SET `title` = 'Termos de Uso', `content` = @terms_text, `legal_version` = '2026-11-20', `status` = 'post',
  `post_at` = IF(`post_at` IS NULL OR `post_at` > NOW(), NOW(), `post_at`), `deleted_at` = NULL
WHERE `id` = @terms_page AND `legal_version` IS NULL;
INSERT INTO `pages` (`author`, `title`, `uri`, `content`, `status`, `legal_version`, `post_at`)
SELECT NULL, 'Termos de Uso', 'termos-de-uso', @terms_text, 'post', '2026-11-20', NOW() FROM DUAL WHERE @terms_page IS NULL;
INSERT INTO `legal_document_versions` (`document_key`, `page_id`, `version`, `title`, `content`, `content_sha256`)
SELECT 'terms', `id`, `legal_version`, `title`, `content`, SHA2(`content`, 256) FROM `pages`
WHERE `uri` = 'termos-de-uso' AND `legal_version` = '2026-11-20'
  AND NOT EXISTS (SELECT 1 FROM `legal_document_versions` WHERE `document_key` = 'terms')
ORDER BY `id` LIMIT 1;
