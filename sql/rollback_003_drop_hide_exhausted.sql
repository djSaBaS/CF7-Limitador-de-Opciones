-- Rollback de la migración 003 (update_003_add_hide_exhausted_column.sql)
-- Elimina la columna hide_exhausted añadida a la tabla principal en MySQL 5.7+.

ALTER TABLE `{prefix}cf7_option_limits` DROP COLUMN `hide_exhausted`;
