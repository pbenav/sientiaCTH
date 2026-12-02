# sientiaCTH - Control de Tiempo y Horarios

[![Version](https://img.shields.io/badge/version-1.3.0-blue.svg)](https://github.com/pbenav/sientiaCTH/releases)
[![Laravel](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com)
[![Livewire](https://img.shields.io/badge/Livewire-3.x-fb70a9.svg)](https://livewire.laravel.com)
[![License](https://img.shields.io/badge/license-AGPL--3.0-blue.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-purple.svg)](https://php.net)

[🇬🇧 English Version](README.en.md)

sientiaCTH es una solución integral de código abierto para la gestión del control horario y la productividad empresarial, compuesta por una potente plataforma web (Laravel + Livewire) y una aplicación móvil multiplataforma (Flutter).

## ✨ Características Destacadas

### 🎯 Gestión de Tiempo
- **SmartClockIn**: Sistema inteligente que detecta automáticamente la siguiente acción (entrada, pausa, salida)
- **Horarios Flexibles**: Soporte para turnos, jornada única, períodos de gracia configurables (incluso cierre de gracia ilimitado) y validación de tramos
- **Modo Kiosco (Numpad)**: Terminal de fichaje táctil ultrarrápido con código de usuario para dispositivos compartidos
- **Fichaje Excepcional**: Tokens seguros para fichajes fuera del horario habitual
- **Sistema de Pausas**: Gestión completa de descansos dentro de la jornada laboral

### 👥 Gestión Empresarial
- **Multi-equipo**: Arquitectura multi-tenant (Jetstream 4 + Livewire 3) para gestionar múltiples departamentos o empresas
- **Sistema de Permisos**: 60+ permisos granulares con 4 roles predefinidos y gestión delegada de usuarios por administradores de equipo
- **Centros de Trabajo**: Gestión de múltiples ubicaciones con geolocalización y NFC
- **Gestión de Festivos**: Calendario automático con API de festivos oficiales
- **Calendario Anual de Vacaciones y Asuntos Propios (TREBEP)**: Planificación anual con modo días hábiles/naturales, control de remanentes del año anterior, Modo Ciclo de clic rápido, switch por equipo (`allow_personal_days`) para habilitar o deshabilitar asuntos propios y contabilidad unificada excluyendo fines de semana y festivos
- **Integración S2S con SientiaMTX**: Sincronización segura servidor a servidor (Sanctum) de historial de asistencia y ausencias con SientiaMTX

### 📊 Reportes y Analytics
- **Informes Profesionales**: Exportación en PDF (Browsershot), Excel y CSV
- **Dashboard Interactivo**: Estadísticas en tiempo real con Chart.js
- **KPIs Visuales**: Indicadores de rendimiento y horas trabajadas vs. programadas
- **Historial Completo**: Filtrado avanzado de fichajes y eventos

### 📱 Aplicación Móvil
- **Flutter Multiplataforma**: Apps nativas para Android e iOS
- **Fichaje NFC**: Soporte para etiquetas NFC en centros de trabajo
- **API RESTful Completa**: 15+ endpoints con autenticación Sanctum
- **Sincronización Offline**: Funcionamiento sin conexión

### 🌍 Internacionalización
- **Multi-idioma**: Soporte completo para Español e Inglés
- **Documentación Bilingüe**: Manuales técnicos en ES/EN
- **Localización Regional**: Formatos de fecha, hora y moneda adaptados

## 📚 Documentación

La documentación detallada está disponible en el directorio `public/docs` y se filtra automáticamente en la aplicación según el idioma de preferencia del usuario:

### Español 🇪🇸
- [Manual de Usuario](public/docs/es/USER_MANUAL.md) - Guía completa para usuarios finales
- [Manual del Desarrollador](public/docs/es/DEVELOPER_MANUAL.md) - Documentación técnica para desarrolladores
- [Referencia API](public/docs/es/REFERENCIA_API.md) - Endpoints de la API móvil
- [Registro de Cambios](public/docs/es/CHANGELOG.md) - Historial completo del proyecto

### English 🇺🇸
- [User Manual](public/docs/en/USER_MANUAL.md) - Complete guide for end users
- [Developer Manual](public/docs/en/DEVELOPER_MANUAL.md) - Technical documentation for developers
- [API Reference](public/docs/en/API_REFERENCE.md) - Mobile API endpoints
- [Changelog](public/docs/en/CHANGELOG.md) - Complete project history

### Technical Documentation 🔧
- [Permission System Analysis](public/docs/technical/PERMISSION_SYSTEM_ANALYSIS.md) - Deep dive into permissions architecture
- [Permission System Guide](public/docs/technical/PERMISSION_SYSTEM_GUIDE.md) - Developer guide for permissions
- [Performance Optimization](public/docs/technical/PERFORMANCE_OPTIMIZATION.md) - Performance improvements and benchmarks

---

## 🛠️ Instalación y Configuración

### Requisitos del Sistema
- **PHP** ^8.2 (recomendado 8.4)
- **Composer** 2.x
- **Node.js** 18.x o superior
- **npm** o **yarn**
- **MySQL** 8.0+ / **MariaDB** 10.5+
- **Extensiones PHP**: PDO, Mbstring, OpenSSL, Tokenizer, XML, Ctype, JSON, BCMath, GD

### Requisitos Opcionales
- **Node.js** con **Puppeteer** para generación de PDFs de alta calidad
- **Redis** para caché y colas (mejora el rendimiento)
- **Supervisor** para workers de colas en producción

### Pasos de Instalación

1. **Clonar el repositorio**:
   ```bash
   git clone https://github.com/pbenav/sientiaCTH.git
   cd sientiaCTH
   ```

2. **Instalar dependencias del servidor (Backend)**:
   ```bash
   composer install
   ```

3. **Instalar dependencias de la interfaz (Frontend)**:
   ```bash
   npm install && npm run build
   ```

4. **Configuración del Entorno**:
   Copia el archivo de ejemplo y configura las credenciales de tu base de datos:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

5. **Base de Datos e Inicialización**:
   El sistema incluye una migración consolidada que crea automáticamente el administrador global (`admin@sientiaCTH.local` / `password`) y el equipo de "Bienvenida":
   ```bash
   php artisan migrate --seed
   ```

6. **Ejecutar el servidor de desarrollo**:
   ```bash
   php artisan serve
   ```

---

## 📱 Aplicación Móvil (Flutter)

El código fuente de la aplicación móvil se encuentra en la carpeta `sientiaCTH_mobile/`. Para generar el paquete de instalación:

1. Acceder a la carpeta: `cd sientiaCTH_mobile`
2. Instalar dependencias: `flutter pub get`
3. Compilar el paquete (APK): `flutter build apk`

---

## 🔒 Seguridad

sientiaCTH implementa múltiples capas de seguridad:

- **Autenticación robusta**: Laravel Sanctum con expiración obligatoria de tokens y soporte 2FA opcional
- **Cabeceras de Seguridad ENS**: Middleware dedicado con CSP, HSTS, X-Frame-Options y cabeceras recomendadas por el Esquema Nacional de Seguridad
- **Bloqueo Anti-Fuerza Bruta**: Protección por intentos fallidos, bloqueo de IP y desbloqueo administrativo por usuario
- **Cumplimiento RGPD y Legal**: Limpieza automática de eventos antiguos (`events:cleanup`) y páginas legales dinámicas editables desde administración
- **SBOM (SPDX / CycloneDX)**: Generación automatizada de inventario de dependencias para auditoría de seguridad
- **Protección CSRF y Sanitización HTML**: En todos los formularios y con HTMLPurifier para contenido de usuarios
- **Auditoría completa**: Registro optimizado por diferencias (`InsertHistory`) de acciones críticas
- **Tokens seguros**: Para fichajes excepcionales, API móvil y sincronización S2S con SientiaMTX

### Reportar Vulnerabilidades

Si encuentras una vulnerabilidad de seguridad, por favor **NO** abras un issue público. Contacta directamente con el mantenedor del proyecto.

---

## 🤝 Contribuciones

Las contribuciones son bienvenidas. Por favor:

1. Fork el proyecto
2. Crea una rama para tu feature (`git checkout -b feature/AmazingFeature`)
3. Commit tus cambios (`git commit -m 'Add: nueva funcionalidad increíble'`)
4. Push a la rama (`git push origin feature/AmazingFeature`)
5. Abre un Pull Request

### Guías de Contribución

- Sigue el estilo de código existente (PSR-12 para PHP)
- Escribe tests para nuevas funcionalidades
- Actualiza la documentación según sea necesario
- Asegúrate de que todos los tests pasen antes de enviar el PR

---

## 👨‍💻 Autor

**Pablo Benavides** ([@pbenav](https://github.com/pbenav))

---

## 🙏 Agradecimientos

- [Laravel](https://laravel.com) - El framework PHP que hace posible este proyecto
- [Livewire](https://laravel-livewire.com) - Para componentes reactivos sin JavaScript
- [Tailwind CSS](https://tailwindcss.com) - Framework CSS utility-first
- [FullCalendar](https://fullcalendar.io) - Librería de calendario interactivo
- [Flutter](https://flutter.dev) - Para la aplicación móvil multiplataforma
- Comunidad de código abierto por sus increíbles herramientas

---

## 📊 Estado del Proyecto

- ✅ **Versión estable**: 1.3.0
- ✅ **Producción**: Sistema probado en entornos reales
- ✅ **Mantenimiento activo**: Actualizaciones y correcciones regulares
- 🚀 **En desarrollo**: Nuevas funcionalidades en el roadmap

Para ver el historial completo de cambios, consulta el [CHANGELOG](public/docs/es/CHANGELOG.md).

---

## 📞 Soporte

- **Documentación**: Revisa los manuales en `public/docs/`
- **Issues**: Reporta bugs o solicita features en [GitHub Issues](https://github.com/pbenav/sientiaCTH/issues)
- **Discusiones**: Únete a las [Discussions](https://github.com/pbenav/sientiaCTH/discussions) para preguntas generales

---

**⭐ Si este proyecto te resulta útil, considera darle una estrella en GitHub**

---

## 📄 Licencia

sientiaCTH es **software libre y gratuito** distribuido bajo la [Licencia GNU AGPL v3](LICENSE) (Affero General Public License).

Esto garantiza que el software seguirá siendo libre para todos sus usuarios. Bajo esta licencia puedes:
- ✅ **Usar**, copiar y distribuir el software de forma gratuita.
- ✅ **Modificar** el código fuente para adaptarlo a tus necesidades.
- ✅ **SaaS**: Si permites que otros interactúen con el software a través de una red, debes poner a disposición de los usuarios el código fuente completo bajo esta misma licencia.

**Autor**: pbenav (2022-2026)  
**Licencia completa**: Ver archivo [LICENSE](LICENSE)

---

## 💖 Apoya el Proyecto

Si este proyecto te resulta útil y te gustaría apoyar su mantenimiento y desarrollo continuo, considera realizar una donación a través de Patreon o Buy Me a Coffee:

👉 **[Apoyar en Patreon](https://www.patreon.com/cw/sientia)**  
👉 **[Invítame a un café](https://buymeacoffee.com/sientia)**

Cualquier apoyo es enormemente agradecido y ayuda a que sientiaCTH siga siendo gratuito y de código abierto para todos.

---

## 🔒 Reporte Responsable

Si descubres alguna vulnerabilidad de seguridad, por favor **NO** la publiques en GitHub Issues. En su lugar, contacta directamente con el equipo de desarrollo para que pueda ser atendida de forma responsable.

---

*© 2022-2026 pbenav - sientiaCTH es software libre bajo licencia GNU AGPL v3*
