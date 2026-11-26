-- Ejecutar una sola vez en la base epgunpr689_db_siscon.
-- Respalda la base antes de aplicar DDL. Es compatible con MySQL/MariaDB.

ALTER TABLE pagos_coordinadores
  MODIFY COLUMN importe DECIMAL(10,2) NULL,
  ADD COLUMN detalle_cursos JSON NULL,
  ADD COLUMN es_excepcional TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN estado VARCHAR(30) NOT NULL DEFAULT 'pendiente';

ALTER TABLE expedientes
  ADD COLUMN pago_coordinador_id BIGINT UNSIGNED NULL,
  ADD INDEX expedientes_pago_coordinador_id_index (pago_coordinador_id),
  ADD CONSTRAINT expedientes_pago_coordinador_id_foreign
    FOREIGN KEY (pago_coordinador_id) REFERENCES pagos_coordinadores(id)
    ON DELETE SET NULL;
