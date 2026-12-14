# SIGD - Sistema Integrado de Gestión Deportiva

Aplicación web para la administración de un club deportivo: representantes, jugadores, entrenadores, material deportivo, usuarios y catálogos del sistema.

**Autor:** Jesús Alfonso Guerrero García

## Tecnologías

- **Backend:** PHP 8 (PDO) con API REST en JSON
- **Base de datos:** MySQL 8
- **Frontend:** HTML, CSS y JavaScript sin frameworks

## Módulos

| Módulo | Vista | API | Escritura permitida a |
|---|---|---|---|
| Representantes | `index.html` | `api/representantes.php` | Administrador, Asistente |
| Jugadores | `jugadores.html` | `api/jugadores.php` | Administrador, Asistente |
| Entrenadores | `entrenadores.html` | `api/entrenadores.php` | Administrador |
| Categorías | `categorias.html` | `api/categorias.php` | Administrador |
| Material deportivo | `material_deportivo.html` | `api/material_deportivo.php` | Administrador |
| Pagos | `pagos.html` | `api/pagos.php` | Administrador, Asistente (solo ellos pueden verlo) |
| Usuarios | `usuarios.html` | `api/usuarios.php` | Administrador (solo él puede verlo) |
| Catálogos | `catalogos.html` | `api/catalogos.php` | Administrador (solo él puede verlo) |

Cualquier usuario con sesión iniciada puede consultar los módulos que no indican lo contrario.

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

1. **Clonar el repositorio** dentro de la carpeta pública de tu servidor web (por ejemplo `htdocs` en XAMPP o `/var/www/html` en Apache):

   ```bash
   git clone https://github.com/<tu-usuario>/<tu-repositorio>.git
   ```

2. **Crear la base de datos** importando el script (desde phpMyAdmin o la terminal):

   ```bash
   mysql -u root -p < gestion_deportiva_db.sql
   ```

3. **Configurar las credenciales**: copia la plantilla y edítala con tus datos de MySQL.

   ```bash
   cp config/config.example.php config/config.local.php
   ```

4. **Abrir la aplicación** en el navegador, por ejemplo `http://localhost/<carpeta>/login.html`.

## Acceso inicial

| Usuario | Contraseña |
|---|---|
| `admin` | `password` |

> **Importante:** cambia esta contraseña desde el módulo de Usuarios después del primer inicio de sesión.

## Características

- Autenticación por sesión y permisos por rol en backend (`requerirRol`) y frontend (`data-roles`, `data-page-roles`).
- Borrado lógico (`borrado_en`) en todas las entidades.
- Registro de auditoría de operaciones (`logs_auditoria`) y de accesos (`logs_acceso`).
- Sincronización de nombre y apellido entre un usuario y su entrenador vinculado mediante un trigger y un procedimiento almacenado.
