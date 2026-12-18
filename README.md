# SIGD - Sistema Integrado de Gestión Deportiva

Aplicación web para la administración de un club deportivo: representantes, jugadores, entrenadores, material deportivo, usuarios y catálogos del sistema.

**Autor:** Jesús Alfonso Guerrero García

## Tecnologías

- **Backend:** PHP 8 (PDO) con API REST en JSON
- **Base de datos:** MySQL 8
- **Frontend:** HTML, CSS y JavaScript sin frameworks

## Módulos

| Módulo | Clave | Vista | API | Permisos iniciales |
|---|---|---|---|---|
| Inicio (Dashboard) | — | `index.html` | `api/dashboard.php` | Todos los autenticados (según sus módulos permitidos) |
| Representantes | `representantes` | `representantes.html` | `api/representantes.php` | Admin (total), Asistente (gestión), Entrenador (consulta) |
| Jugadores | `jugadores` | `jugadores.html` | `api/jugadores.php` | Admin (total), Asistente (gestión), Entrenador (consulta) |
| Entrenadores | `entrenadores` | `entrenadores.html` | `api/entrenadores.php` | Admin (total), Asistente y Entrenador (consulta) |
| Categorías | `categorias` | `categorias.html` | `api/categorias.php` | Admin (total), Asistente y Entrenador (consulta) |
| Material deportivo | `material_deportivo` | `material_deportivo.html` | `api/material_deportivo.php` | Admin (total), Asistente y Entrenador (consulta) |
| Pagos | `pagos` | `pagos.html` | `api/pagos.php` | Admin (total), Asistente (gestión) |
| Usuarios | `usuarios` | `usuarios.html` | `api/usuarios.php` | Admin (total) |
| Roles | `roles_usuario` | `roles.html` | `api/roles.php` | Admin (total) |
| Catálogos | `catalogos` | `catalogos.html` | `api/catalogos.php` | Admin (total) |

Los permisos son dinámicos por rol y módulo (`modulos` + `rol_modulo`): desde el módulo **Roles** pueden crearse nuevos roles y asignarles acceso de **consulta** o **gestión** sobre cualquier combinación de módulos.

## Estructura

```
├── api/                    # Endpoints REST (GET, POST, PUT, DELETE)
├── config/
│   ├── auth.php            # Sesión y control de roles
│   ├── conexion.php        # Conexión PDO y registro de auditoría
│   └── config.example.php  # Plantilla de credenciales
├── css/estilos.css
├── js/                     # Lógica del frontend por módulo (guard.js valida sesión y roles)
├── *.html                  # Vistas
└── gestion_deportiva_db.sql  # Esquema, trigger, procedimiento y datos iniciales
```

## Instalación

1. **Clonar el repositorio** (en cualquier carpeta si usarás el servidor embebido de PHP, o dentro de la carpeta pública de tu servidor web como `htdocs` en XAMPP o `/var/www/html` en Apache):

   ```bash
   git clone https://github.com/<tu-usuario>/<tu-repositorio>.git
   cd <tu-repositorio>
   ```

2. **Crear la base de datos** importando el script (desde phpMyAdmin o la terminal):

   ```bash
   mysql -u root -p < gestion_deportiva_db.sql
   ```

3. **Configurar las credenciales**: copia la plantilla y edítala con tus datos de MySQL (asegúrate de tener MySQL en ejecución y la extensión `pdo_mysql` habilitada en PHP).

   ```bash
   cp config/config.example.php config/config.local.php
   ```

4. **Ejecutar la aplicación** usando cualquiera de estas dos opciones:

   - **Opción A: Servidor embebido de PHP (ideal para desarrollo local sin Apache/XAMPP)**

     Desde la raíz del proyecto ejecuta:

     ```bash
     php -S localhost:8000
     ```

     Luego abre `http://localhost:8000/login.html` (o `http://localhost:8000/`) en tu navegador. Si quieres probar desde otro dispositivo en la misma red local (por ejemplo, un teléfono), inicia el servidor con `php -S 0.0.0.0:8000` y accede usando la IP local de tu equipo.

     > **Nota:** el servidor embebido de PHP es solo para desarrollo y pruebas locales, no para producción.

   - **Opción B: Apache / Nginx / XAMPP**

     Si clonaste el proyecto en el directorio público del servidor web, abre `http://localhost/<carpeta>/login.html`.

## Acceso inicial

| Usuario | Contraseña |
|---|---|
| `admin` | `password` |

> **Importante:** cambia esta contraseña desde el módulo de Usuarios después del primer inicio de sesión.

## Características

- Autenticación por sesión y permisos dinámicos por rol y módulo en backend (`requerirPermiso`) y frontend (`data-permiso`, `data-page-modulo`).
- Borrado lógico (`borrado_en`) en todas las entidades.
- Registro de auditoría de operaciones (`logs_auditoria`) y de accesos (`logs_acceso`).
- Sincronización de nombre y apellido entre un usuario y su entrenador vinculado mediante un trigger y un procedimiento almacenado.
- Dashboard inicial (`index.html`) respaldado por funciones almacenadas en MySQL para las métricas de los módulos permitidos.
