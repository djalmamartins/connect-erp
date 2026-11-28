-- Acessos pessoa a pessoa (ADR 0691, pedido do Djalma em 28/11/2026): todos da equipe entram no SAC e no
-- Talk; o Studio deixa de vir pelo papel do Gerente e passa a ser liberado por pessoa e por parte (Conteúdo,
-- Visão geral, Gestão), na tela de usuários do ERP. Idempotente. Ninguém perde acesso: quem já é Gerente
-- recebe, como exceção individual "Liberar", cada parte do Studio que o papel dava.

-- 1. Financeiro passa a entrar no SAC (Help Desk e app Connect SAC) e no Talk, como os outros papéis da equipe.
INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p ON p.slug IN ('support.manage','talk.access')
WHERE r.slug IN ('manager','financial','operator','attendant');

-- 2. Gerentes atuais: cada parte do Studio que vinha do papel vira exceção "Liberar" da própria pessoa
--    (sem mexer numa exceção que já existia, inclusive um "Bloquear").
INSERT IGNORE INTO `access_user_overrides` (`user_id`,`permission_id`,`effect`,`assigned_by`)
SELECT ur.user_id, p.id, 'allow', NULL
FROM `access_user_roles` ur
JOIN `access_roles` r ON r.id = ur.role_id AND r.slug = 'manager'
JOIN `access_role_permissions` rp ON rp.role_id = r.id
JOIN `access_permissions` p ON p.id = rp.permission_id AND p.slug IN (
  'studio.access','dashboard.view','reports.view','notifications.manage','pages.manage','articles.manage',
  'media.manage','slides.manage','testimonials.manage','faqs.manage');

-- 3. O papel Gerente deixa de dar o Studio: daqui em diante é pessoa a pessoa.
DELETE rp FROM `access_role_permissions` rp
JOIN `access_roles` r ON r.id = rp.role_id AND r.slug = 'manager'
JOIN `access_permissions` p ON p.id = rp.permission_id AND p.slug IN (
  'studio.access','dashboard.view','reports.view','notifications.manage','pages.manage','articles.manage',
  'media.manage','slides.manage','testimonials.manage','faqs.manage');
