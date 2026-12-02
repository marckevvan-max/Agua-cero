# SIMCRA · Agua-cero (XAMPP + phpMyAdmin)

## Instalación (una sola vez)
1. Copia esta carpeta a `C:\xampp\htdocs\` y llámala **simcra**.
2. En el panel de XAMPP enciende **Apache** y **MySQL**.
3. Abre phpMyAdmin (http://localhost/phpmyadmin) > pestaña **Importar** (a nivel de servidor,
   sin entrar a ninguna base) > elige `sql/simcra.sql` > **Importar**.
   Esto crea la base `simcra` con las tablas y los 2 usuarios.
4. (Opcional) Importa también `sql/datos_ejemplo.sql` para ver el sistema con datos de prueba.
5. Entra a **http://localhost/simcra/**

## Usuarios
| Usuario | Contraseña inicial |
|---------|--------------------|
| Evann   | Evann-2026         |
| Julian  | Julian-2026        |

Cambiar una contraseña (en CMD, dentro de la carpeta simcra):

    C:\xampp\php\php.exe cambiar_clave.php Evann MiNuevaClave

Si tu MySQL tiene contraseña para root, ponla en `config.php`.

## Qué se guarda
Fugas (con foto e historial de cambios de estado), consumos, nivel de cisternas, meta de ahorro y tema de cada usuario.

## Versión de un solo archivo
`simcra.html` es todo el sistema en un solo HTML (sin servidor). Se abre con doble clic y guarda los datos en el navegador.
