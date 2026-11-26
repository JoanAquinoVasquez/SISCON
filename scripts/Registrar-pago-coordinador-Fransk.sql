-- SISCON: registro excepcional de pago de coordinador
-- Requiere aplicar primero la migración Laravel:
-- 2026_11_24_000001_add_exceptional_coordinator_payment_support.php
-- Ejecutar en la base SISCON correcta. El script aborta si ya encuentra el expediente.

START TRANSACTION;

SET @coordinador_id := NULL;
SET @programa_id := 124;
SET @pago_id := NULL;
SET @expediente_id := NULL;

SELECT id INTO @coordinador_id
FROM coordinadores
WHERE nombres = 'Fransk Amarildo'
  AND apellido_paterno = 'Carrasco'
  AND apellido_materno = 'Solano'
  AND deleted_at IS NULL
LIMIT 1;

-- Protección: no duplicar expediente ni pago especial de este caso.
SELECT id INTO @expediente_id
FROM expedientes
WHERE numero_expediente_mesa_partes = '3676-2026-EPG-VIRTUAL'
  AND deleted_at IS NULL
LIMIT 1;

-- Si el coordinador no existe, se crea como interno y masculino.
INSERT INTO coordinadores
    (nombres, apellido_paterno, apellido_materno, titulo_profesional, genero, tipo_coordinador, created_at, updated_at)
SELECT 'Fransk Amarildo', 'Carrasco', 'Solano', 'Msc.', 'M', 'interno', NOW(), NOW()
WHERE @coordinador_id IS NULL
  AND @expediente_id IS NULL;

SET @coordinador_id := COALESCE(@coordinador_id, LAST_INSERT_ID());

-- Asociar al programa 124 si la relación aún no existe.
INSERT INTO coordinador_programa (coordinador_id, programa_id, fecha_inicio, fecha_fin, created_at, updated_at)
SELECT @coordinador_id, @programa_id, '2026-07-01', '2026-10-31', NOW(), NOW()
WHERE @coordinador_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM coordinador_programa
    WHERE coordinador_id = @coordinador_id AND programa_id = @programa_id
  );

-- Un pago por el expediente completo, importe NULL = pendiente de cálculo.
INSERT INTO pagos_coordinadores
    (coordinador_id, programa_id, mes, anio, importe, es_excepcional, detalle_cursos, created_at, updated_at)
SELECT @coordinador_id, @programa_id, 'Pago único', 2026, NULL, 1,
       JSON_ARRAY(
         JSON_OBJECT('curso_id',397,'nombre','BIOSEGURIDAD Y GESTIÓN DE LA CALIDAD EN EL LABORATORIO DE MICROBIOLOGÍA CLÍNICA','fechas',JSON_ARRAY('2026-07-11','2026-07-12','2026-07-18','2026-07-19','2026-07-25','2026-07-26','2026-08-01','2026-08-02')),
         JSON_OBJECT('curso_id',398,'nombre','INVESTIGACION EN MICROBIOLOGIA','fechas',JSON_ARRAY('2026-08-15','2026-08-16','2026-08-22','2026-08-29','2026-08-30','2026-09-05','2026-09-06','2026-09-12','2026-09-13')),
         JSON_OBJECT('curso_id',399,'nombre','BIOINFORMATICA','fechas',JSON_ARRAY('2026-10-10','2026-10-11','2026-10-17','2026-10-18','2026-10-24'))
       ), NOW(), NOW()
WHERE @coordinador_id IS NOT NULL AND @expediente_id IS NULL;

SET @pago_id := LAST_INSERT_ID();

INSERT INTO expedientes
    (numero_expediente_mesa_partes, numero_documento, fecha_mesa_partes,
     fecha_recepcion_contabilidad, remitente, tipo_asunto, descripcion_asunto,
     programa_id, pago_coordinador_id, created_at, updated_at)
SELECT '3676-2026-EPG-VIRTUAL', 'Oficio N° 090-2026-VIRTUAL-FCCBB-UP',
       '2026-11-20', '2026-11-24',
       'Dr. Jorge Victor Wilfredo Cachay Wester', 'descripcion',
       'Pago excepcional al coordinador Msc. Fransk Amarildo Carrasco Solano de la Segunda Especialidad en Microbiología Clínica. Cursos: BIOSEGURIDAD Y GESTIÓN DE LA CALIDAD EN EL LABORATORIO DE MICROBIOLOGÍA CLÍNICA (11, 12, 18, 19, 25 y 26 de julio; 1 y 2 de agosto de 2026); INVESTIGACION EN MICROBIOLOGIA (15, 16, 22, 29 y 30 de agosto; 5, 6, 12 y 13 de setiembre de 2026); BIOINFORMATICA (10, 11, 17, 18 y 24 de octubre de 2026). Importe pendiente de determinación.',
       @programa_id, @pago_id, NOW(), NOW()
WHERE @expediente_id IS NULL AND @pago_id IS NOT NULL;

COMMIT;

SELECT @coordinador_id AS coordinador_id, @pago_id AS pago_coordinador_id,
       LAST_INSERT_ID() AS expediente_id;
