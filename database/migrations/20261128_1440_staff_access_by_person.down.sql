-- Volta da ADR 0691: o Gerente recebe de novo o Studio pelo papel e o Financeiro sai do SAC e do Talk.
-- As exceções "Liberar" criadas para os Gerentes ficam (dão o mesmo acesso que o papel volta a dar).
INSERT IGNORE INTO `access_role_permissions` (`role_id`,`permission_id`)
SELECT r.id, p.id FROM `access_roles` r JOIN `access_permissions` p ON p.slug IN (
  'studio.access','dashboard.view','reports.view','notifications.manage','pages.manage','articles.manage',
  'media.manage','slides.manage','testimonials.manage','faqs.manage')
WHERE r.slug = 'manager';

DELETE rp FROM `access_role_permissions` rp
JOIN `access_roles` r ON r.id = rp.role_id AND r.slug = 'financial'
JOIN `access_permissions` p ON p.id = rp.permission_id AND p.slug IN ('support.manage','talk.access');
