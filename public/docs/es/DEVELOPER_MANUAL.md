# Manual del Desarrollador - sientiaCTH (Control de Tiempo y Horarios)

Este documento proporciona una guía técnica detallada para desarrolladores que deseen mantener o extender el sistema sientiaCTH.

## 📋 Tabla de Contenidos

1. [Licencia y Términos de Uso](#1-licencia-y-términos-de-uso)
2. [Arquitectura del Sistema](#2-arquitectura-del-sistema)
3. [Stack Tecnológico](#3-stack-tecnológico)
4. [Estructura del Proyecto](#4-estructura-del-proyecto)
5. [Base de Datos y Modelos](#5-base-de-datos-y-modelos)
6. [Lógica de Negocio (Services)](#6-lógica-de-negocio-services)
7. [Frontend y Livewire 3](#7-frontend-y-livewire-3)
8. [API, Aplicación Móvil e Integración S2S](#8-api-aplicación-móvil-e-integración-s2s)
9. [Comandos Artisan](#9-comandos-artisan)
10. [Despliegue y Configuración](#10-despliegue-y-configuración)
11. [Seguridad, ENS, RGPD y Auditoría](#11-seguridad-ens-rgpd-y-auditoría)

---

## 1. Licencia y Términos de Uso

### Software Libre bajo Licencia GNU AGPL v3

sientiaCTH (Control de Tiempo y Horarios) es **software libre y gratuito** distribuido bajo la [Licencia GNU AGPL v3](../../../LICENSE) (Affero General Public License v3.0).

**Copyright © 2022-2026 pbenav**

#### Permisos

Bajo esta licencia, tienes permitido:
- ✅ **Uso comercial y privado**: Usar el software libremente en entornos personales, públicos o empresariales.
- ✅ **Modificación**: Adaptar el código fuente a tus necesidades.
- ✅ **Distribución**: Compartir el software original o modificado.

#### Condiciones

- 📄 **Copyleft fuerte (incluyendo SaaS)**: Si distribuyes versiones modificadas o permites que terceros interactúen con el software a través de una red (SaaS), debes poner a disposición de los usuarios el código fuente completo bajo la misma licencia **GNU AGPL v3**.
- 📄 **Aviso de copyright y licencia**: Conserva el aviso de autoría y el texto completo de la licencia en todas las copias o porciones sustanciales.

#### Limitaciones

- ⚠️ **Sin garantía**: El software se proporciona "tal cual", sin garantías de ningún tipo.
- ⚠️ **Sin responsabilidad**: Los autores no se hacen responsables de daños derivados del uso del software.

#### Encabezado de Licencia para Archivos de Código

Al crear nuevos archivos PHP, utiliza el siguiente encabezado estándar:

```php
<?php

/**
 * sientiaCTH - Control de Tiempo y Horarios
 *
 * Este archivo es parte de sientiaCTH, una plataforma integral de gestión
 * de tiempo y control horario empresarial.
 *
 * @package     sientiaCTH
 * @author      pbenav
 * @copyright   2022-2026 pbenav
 * @license     GNU AGPL v3
 * @link        https://github.com/pbenav/sientiaCTH
 * @since       Version 1.3.0
 */
```

Para más detalles, consulta el archivo [LICENSE](../../../LICENSE) en la raíz del proyecto.

> [!TIP]
> **¿Te gusta el proyecto?** Considera apoyarlo en [Patreon](https://www.patreon.com/cw/sientia) para asegurar su desarrollo continuo.

---

## 2. Arquitectura del Sistema

sientiaCTH sigue una arquitectura monolítica modular basada en el framework Laravel. El sistema está diseñado para ser escalable y fácil de mantener, utilizando patrones como **Service Pattern** y carga ansiosa estricta (`Model::preventLazyLoading()`) para prevenir consultas N+1 en desarrollo y producción.

### Flujo de Datos
El flujo típico de una **Request** en sientiaCTH es:
1. **Route**: Define el **Endpoint** (web, Livewire o API Sanctum).
2. **Middleware**: Gestiona autenticación, permisos por equipo, **Locale** y cabeceras de seguridad **ENS**.
3. **Controller / Livewire Component**: Gestiona la validación y la lógica de presentación.
4. **Service**: Contiene la lógica de negocio pura (fichaje, TREBEP, ajuste de jornadas, seguridad).
5. **Model**: Interactúa con la base de datos mediante Eloquent.

---

## 3. Stack Tecnológico

- **Backend**: Laravel 10.x (PHP `^8.2`, recomendado PHP `8.4`).
- **Multi-tenancy y Auth**: Laravel Jetstream 4.x + Laravel Sanctum.
- **Frontend**: Livewire 3.x, Alpine.js y Tailwind CSS (TALL Stack).
- **Database**: MySQL 8.0+ / MariaDB 10.5+.
- **Informes PDF**: Browsershot (Puppeteer/Chromium) con fallback a mPDF.
- **Mobile**: Flutter (Dart) con arquitectura BLoC y soporte NFC.
- **DevOps**: Docker, Composer 2, Node.js 18+, npm, SBOM (SPDX / CycloneDX).

---

## 4. Estructura del Proyecto

### Directorios Clave
- `app/Http/Controllers`: Controladores web, API móvil y endpoints S2S.
- `app/Livewire`: Componentes reactivos Livewire 3 (p. ej., `AnnualVacationCalendar`, `SmartClockIn`, `UpdateTeamAnnualLeaveConfigForm`, `UpdateVacationPreferencesForm`).
- `app/Models`: Entidades Eloquent y relaciones.
- `app/Services`: Lógica central de negocio (`SmartClockInService`, `PersonalDaysService`, `EventAdjustmentService`, `LoginSecurityService`, etc.).
- `app/Console/Commands`: Tareas Artisan programables (TREBEP, sincronización MTX, limpieza RGPD, cierre automático).
- `database/migrations`: Definición idempotente del esquema de base de datos.
- `database/seeders`: Datos iniciales, roles y permisos.

---

## 5. Base de Datos y Modelos

### Modelos Principales
- **User**: Datos del trabajador (incluyendo DNI/NIE, idioma, código de fichaje, metadatos `UserMeta`) y pertenencia a equipos.
- **Team**: Multi-inquilino de Jetstream con preferencias de jornada, márgenes de gracia y el interruptor `allow_personal_days` (`Team::allowsPersonalDays()`) que controla si el equipo gestiona días de asuntos propios.
- **Event** y **EventType**: Registros de fichaje, pausas, vacaciones y ausencias con colores configurables por equipo y cálculo unificado de días efectivos (`Event::getEffectiveDaysForUser()`).
- **TeamAnnualLeaveConfig**: Configuración anual de vacaciones del equipo (modo días hábiles vs. días naturales, remanentes y límites).
- **PersonalDayBalance**: Saldo anual de días de asuntos propios y bonificaciones por antigüedad (trienios TREBEP) por usuario y ejercicio.
- **WorkCenter**: Centros de trabajo físicos, geolocalización, etiquetas NFC y soporte para terminales en Modo Kiosco.
- **Holiday**: Calendario de festivos oficiales por equipo/ubicación.
- **FailedLoginAttempt** y **PermissionAuditLog**: Control de intentos fallidos de acceso y auditoría de permisos.

### Migrations y Schema
El **Schema** se mantiene mediante **Migrations** para asegurar la consistencia entre entornos.

**Idempotencia**: Todas las migraciones deben ser diseñadas para ejecutarse múltiples veces sin fallar, utilizando comprobaciones como `Schema::hasColumn()` y `Schema::hasTable()`.

![Diagrama de Base de Datos](images/db-schema.png)
*Caption: Diagrama entidad-relación simplificado del sistema sientiaCTH.*

---

## 6. Lógica de Negocio (Services)

### SmartClockInService
Es el corazón del sistema de fichaje. Gestiona:
- Detección automática de siguiente acción (entrada, pausa, reanudación, salida).
- Validación de márgenes de tiempo, turnos de jornada única y cierres de gracia (incluyendo modo ilimitado).
- Generación de **Tokens** para fichajes excepcionales y soporte para el **Modo Kiosco (Numpad)**.
- **Cálculo de Jornadas**: Conversión de minutos netos a días equivalentes según `work_schedule`.

### PersonalDaysService (Motor TREBEP)
Implementa las reglas de cálculo anual de vacaciones y días de asuntos propios:
- Cálculo de cupos base (22 días hábiles o 30 días naturales) y días adicionales por antigüedad (trienios).
- Control de remanentes del ejercicio anterior con reseteo automático al agotarse.
- Respeto al interruptor por equipo `Team::allowsPersonalDays()`: cuando está desactivado, deshabilita la gestión y cálculos de asuntos propios para ese equipo.
- Contabilidad unificada de días efectivos excluyendo fines de semana y festivos oficiales en modo hábil y siempre para asuntos propios.

### EventAdjustmentService
Controla los límites máximos de duración de jornada y ofrece el asistente de ajuste automático (inicio, fin o reparto proporcional entre tramos).

### LoginSecurityService
Gestiona la protección contra fuerza bruta, registro de intentos fallidos (`FailedLoginAttempt`), bloqueo de IP y desbloqueo administrativo por usuario desde la gestión de equipo.

### Audit Log & History (InsertHistory Trait)
El sistema de auditoría está optimizado para alta eficiencia:
- **Diff Storage**: Solo almacena los campos modificados comparando atributos.
- **Memory Optimization**: Elimina relaciones Eloquent cargadas antes de serializar a JSON.
- **LongText Support**: Columnas preparadas para grandes volúmenes de auditoría.

---

## 7. Frontend y Livewire 3

La interfaz de usuario utiliza plantillas **Blade** enriquecidas con componentes **Livewire 3** (`app/Livewire`) y **Alpine.js**, manteniendo una experiencia reactiva fluida sin la complejidad de una SPA independiente.

- **Calendario Anual (`AnnualVacationCalendar`)**: Renderiza los 12 meses con Modo Ciclo por defecto (`cycle`), colores reales de `EventType`, desglose de remanentes y adaptación automática al estado de `allow_personal_days` del equipo activo.
- **Panel Táctil / Modo Kiosco (`Numpad`)**: Componente compacto de alta legibilidad optimizado para pantallas táctiles y terminales compartidos.
- **Estilos con Tailwind CSS**: Configuración centralizada en `tailwind.config.js` compilada con Vite.

---

## 8. API, Aplicación Móvil e Integración S2S

### API REST y App Móvil (Flutter)
La aplicación móvil se comunica con el backend mediante **Laravel Sanctum** con expiración obligatoria de tokens personales.

#### Endpoints Principales
- `POST /api/login`: Autenticación y obtención de **Token**.
- `GET /api/clock-status`: Estado actual del fichaje del usuario.
- `POST /api/clock-in`: Registro de entrada, pausa o salida (incluyendo lectura NFC).

Consulta todos los endpoints en la [Referencia API](REFERENCIA_API.md).

### Sincronización Servidor-a-Servidor (S2S) con SientiaMTX
sientiaCTH integra un canal seguro S2S autenticado mediante Sanctum para sincronizar el historial de asistencia, ausencias y vacaciones hacia **SientiaMTX**, tanto en tiempo real como mediante re-sincronización histórica por consola (`mtx:sync-history`).

---

## 9. Comandos Artisan

Comandos personalizados clave para operación y mantenimiento:

### RRHH, Vacaciones (TREBEP) y Fichajes
- `php artisan hr:process-personal-days {--date=YYYY-MM-DD}`: Procesa y actualiza los saldos anuales de asuntos propios y antigüedad TREBEP (admite fecha de simulación).
- `php artisan events:autoclose`: Cierra automáticamente jornadas abiertas vencidas según las reglas de cada equipo.
- `php artisan events:verify-and-fix {--dry-run}`: Verifica y repara inconsistencias en eventos, horas extra y registros heredados.

### Integración SientiaMTX y Cumplimiento RGPD
- `php artisan mtx:sync-history {--from=YYYY-MM-DD} {--y}`: Sincroniza el historial de eventos con SientiaMTX desde la fecha indicada (`--y` omite confirmación interactiva en despliegues/cron).
- `php artisan events:cleanup {--dry-run}`: Depura eventos antiguos conforme a la política de retención RGPD (recomendado ejecutar primero con `--dry-run`).

### Base de Datos, Permisos y Utilidades
- `php artisan db:verify-schema {--fix} {--table=nombre}`: Verifica la integridad del esquema en producción y repara columnas faltantes.
- `php artisan permissions:update`: Sincroniza la matriz de permisos (`PermissionMatrix`) y roles del sistema.
- `php artisan browsershot:detect`: Comprueba las dependencias de Chromium/Puppeteer para la generación de informes PDF.

---

## 10. Despliegue y Configuración

### Archivo `.env`
La configuración sensible se gestiona mediante `.env` (base de datos, correo, `APP_KEY`, credenciales S2S con SientiaMTX, expiración de tokens Sanctum y parámetros de retención RGPD).

### Build y Assets
```bash
composer install --no-dev --optimize-autoloader
npm install && npm run build
php artisan migrate --force
php artisan optimize
```

---

## 11. Seguridad, ENS, RGPD y Auditoría

### Seguridad y Esquema Nacional de Seguridad (ENS)
- **Cabeceras HTTP ENS**: Middleware dedicado con CSP, HSTS, `X-Frame-Options`, `X-Content-Type-Options` y `Referrer-Policy`.
- **Autenticación y Contraseñas**: Hashing Bcrypt, tokens Sanctum con expiración obligatoria y 2FA opcional.
- **Protección Anti-Fuerza Bruta**: Rate limiting, seguimiento de `FailedLoginAttempt`, bloqueo de IP y desbloqueo granular por usuario.
- **Sanitización y CSRF**: Protección CSRF en todos los formularios y `HtmlSanitizerService` (HTMLPurifier) para contenido enriquecido.
- **SBOM (SPDX / CycloneDX)**: Generación de inventario de componentes de software para cumplimiento y auditorías ENS.

### Cumplimiento RGPD y Legal
- **Retención de Datos**: Comando programable `events:cleanup` para limpieza periódica automatizada.
- **Páginas Legales Dinámicas**: Aviso legal, política de privacidad y condiciones editables desde administración sin redesplegar código.

### Logs y Auditoría
Los errores y eventos críticos se registran en `storage/logs/laravel.log`, complementados por la auditoría de cambios en base de datos (`InsertHistory` y `PermissionAuditLog`).

---

## 💖 Apoyar el Desarrollo

Si sientiaCTH te ayuda en tu flujo de trabajo o en tu empresa, considera apoyarnos en Patreon:

👉 **[sientiaCTH en Patreon](https://www.patreon.com/cw/sientia)**

---
*Manual del Desarrollador - Versión 1.3.0*
*© 2022-2026 sientiaCTH Team (GNU AGPL v3)*
