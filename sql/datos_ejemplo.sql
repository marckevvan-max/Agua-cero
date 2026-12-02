-- OPCIONAL: datos de ejemplo (14 dias de consumo y 3 fugas). Importar DESPUES de simcra.sql.
USE simcra;
INSERT INTO consumos (fecha, cisterna_id, lectura_ini, lectura_fin, litros) VALUES
 (DATE_SUB(CURDATE(), INTERVAL 13 DAY),1,0,14200,14200),(DATE_SUB(CURDATE(), INTERVAL 12 DAY),1,0,13800,13800),
 (DATE_SUB(CURDATE(), INTERVAL 11 DAY),1,0,14900,14900),(DATE_SUB(CURDATE(), INTERVAL 10 DAY),1,0,15100,15100),
 (DATE_SUB(CURDATE(), INTERVAL 9 DAY),1,0,13600,13600),(DATE_SUB(CURDATE(), INTERVAL 8 DAY),1,0,12800,12800),
 (DATE_SUB(CURDATE(), INTERVAL 7 DAY),1,0,12500,12500),(DATE_SUB(CURDATE(), INTERVAL 6 DAY),1,0,14500,14500),
 (DATE_SUB(CURDATE(), INTERVAL 5 DAY),1,0,14100,14100),(DATE_SUB(CURDATE(), INTERVAL 4 DAY),1,0,15300,15300),
 (DATE_SUB(CURDATE(), INTERVAL 3 DAY),1,0,14800,14800),(DATE_SUB(CURDATE(), INTERVAL 2 DAY),1,0,13900,13900),
 (DATE_SUB(CURDATE(), INTERVAL 1 DAY),1,0,21500,21500),(CURDATE(),1,0,12400,12400);
INSERT INTO fugas (ubicacion,tipo,descripcion,prioridad,estado,fecha_reporte,fecha_atencion) VALUES
 ('Sanitarios edificio A','Tubería rota','Sale agua por la base del lavabo.','Alta','Pendiente',DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL 1 DAY,'%Y-%m-%dT%H:%i:%sZ'),NULL),
 ('Bebederos','Llave goteando','Gotea todo el día.','Media','En atención',DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL 3 DAY,'%Y-%m-%dT%H:%i:%sZ'),NULL),
 ('Jardín','Llave goteando','Llave de riego mal cerrada.','Baja','Resuelta',DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL 9 DAY,'%Y-%m-%dT%H:%i:%sZ'),DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL 6 DAY,'%Y-%m-%dT%H:%i:%sZ'));
INSERT INTO fugas_historial (fuga_id, estado_anterior, estado_nuevo, fecha)
 SELECT id, NULL, 'Pendiente', fecha_reporte FROM fugas;
