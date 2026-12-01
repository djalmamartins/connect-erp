-- Volta da ADR 0744: o papel Auxiliar administrativo só sai se ninguém estiver com ele (troque o papel dessas
-- pessoas antes em Configurações › Usuários do Sistema). As permissões do papel saem junto.
DELETE rp FROM `access_role_permissions` rp
JOIN `access_roles` r ON r.id = rp.role_id AND r.slug = 'admin_assistant'
WHERE NOT EXISTS (SELECT 1 FROM `access_user_roles` ur WHERE ur.role_id = r.id);
DELETE FROM `access_roles` WHERE `slug` = 'admin_assistant'
  AND NOT EXISTS (SELECT 1 FROM `access_user_roles` ur WHERE ur.role_id = `access_roles`.id);
