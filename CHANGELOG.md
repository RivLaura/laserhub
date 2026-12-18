# Changelog

Todos los cambios relevantes de LaserHub (Comunidad Láser) se documentan en este archivo.

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y el proyecto usa [Versionado Semántico](https://semver.org/lang/es/):

- **MAJOR** (`X.0.0`): cambios que rompen compatibilidad (datos, rutas o flujos que dejan de funcionar como antes).
- **MINOR** (`1.X.0`): nuevas funcionalidades compatibles.
- **PATCH** (`1.0.X`): correcciones de errores y ajustes menores.

## [Sin publicar]

### Agregado

- Catálogo público: cualquier visitante, sin iniciar sesión, puede explorar las experiencias aprobadas con búsqueda y filtros, abrir la página de cada una y compartir su enlace. Cada página tiene descripción, URL canónica, etiquetas Open Graph y Twitter para la vista previa en redes, y datos estructurados (schema.org). Se suma `/sitemap.xml` con las experiencias publicables. Publicar, editar, moderar y usar el asistente siguen requiriendo cuenta, y nunca se muestra contenido sin aprobar ni la foto de perfil del autor a visitantes.
- Parámetros láser estructurados: potencia (% o W), velocidad (mm/s), frecuencia (kHz), pasadas e intervalo de línea (mm) se reconocen al guardar, en los parámetros técnicos y en los de Hatch, y se guardan también en una unidad común (mm/min, Hz, µm y DPI se convierten). El catálogo suma filtros por rango para esos parámetros, las tarjetas muestran un resumen y se pueden comparar 2 o 3 experiencias lado a lado en `/experiencias/comparar`. El formulario ofrece atajos para agregarlos y avisa si un valor no se reconoce. Una migración clasifica los datos existentes sin modificar lo escrito: lo que no se puede interpretar (rangos, texto, potencia o velocidad sin unidad) queda como texto libre. `php artisan parameters:reclassify` recalcula la clasificación.

### Cambiado

- Rediseño v4 "el muestrario": nueva estructura en toda la interfaz, tomada del interior de una máquina láser. La portada abre con la pregunta "¿Con qué potencia y velocidad lo hago?" y un muestrario de los 13 materiales sobre una cama de panal, cada uno con su cantidad real de experiencias y enlace al catálogo filtrado; siguen los cuatro tipos de trabajo (también con su cifra y enlace), una bitácora con las últimas experiencias publicadas y su potencia y velocidad, el recorrido para publicar, el asistente, y el equipo junto a las preguntas frecuentes. El catálogo filtra por material con muestras con foto y por tipo de trabajo con pestañas, y muestra los resultados en una lista con los parámetros alineados para comparar. El detalle pone los parámetros en una placa fija junto a la foto y el texto se lee de corrido. Tipografías Anybody (títulos) e IBM Plex Sans (texto), paleta grafito, aluminio y naranja de la tapa de acrílico, y esquinas cortas en botones y campos. La portada pasa a un controlador (`HomeController`) que lee el catálogo con caché de 10 minutos.
- Rediseño completo de la interfaz (v3): portada oscura a pantalla completa con el título que se graba con un haz láser al cargar y la matriz de prueba que se quema celda por celda; secciones con más aire y sin cajas, conversación de ejemplo del asistente, cinta de materiales con pausa y preguntas frecuentes que se despliegan. Encabezado y pie públicos en el azul noche de la marca, fichas del catálogo sin marco, detalle con los parámetros técnicos en un panel oscuro, inicio de sesión con la foto de la máquina, barra lateral oscura en el panel, botones en forma de píldora y títulos condensados en toda la app. Las animaciones se apagan con movimiento reducido.
- Rediseño visual: tipografía Archivo (títulos semicondensados, cifras tabulares), paleta con nombres de marca en el tema (`ink`, `brand`, `beam`, `paper`, `rule`) y botones primarios de Flux en el azul de la marca. La portada suma una matriz de prueba de potencia × velocidad junto a la foto, secciones alineadas a la izquierda y preguntas frecuentes en lista. Las fichas del catálogo muestran material y tipo de trabajo en celdas, el detalle presenta los parámetros técnicos como hoja de valores grandes, y el inicio de sesión pasa a dos columnas.

### Mantenimiento

- Dependencias npm actualizadas (Tailwind 4.3.5, vite-plus 1.10.0, concurrently 10.1.0, laravel-vite-plugin 3.2.1) y alias `vite` alineado con `vite-plus-core` 8.4.2000. Dependabot ya no propone `vite-plus` ni `vite` porque requieren alinear el alias a mano.

## [1.0.0] - 2026-12-18

Primera versión estable. Corresponde al MVP presentado como proyecto final de la carrera, desarrollado en equipo a lo largo de tres sprints (tareas SCRUM-50 a SCRUM-253, pull requests #1 a #184 del repositorio original).

### Cuentas y seguridad

- Registro, inicio y cierre de sesión, con verificación de correo electrónico (envío real mediante Brevo SMTP y plantillas propias de verificación y recuperación).
- Restricción de funciones a usuarios no verificados y protección de rutas autenticadas.
- Roles y permisos con Spatie Permission: rol inicial para usuarios registrados y área administrativa protegida.
- Autenticación en dos pasos (2FA) obligatoria para administradores, con códigos de recuperación copiables.
- Provisión segura de cuentas administradoras iniciales y endurecimiento de la configuración para producción.

### Experiencias láser

- Carga de experiencias con información descriptiva y técnica: material, tipo de trabajo (corte, grabado, marcado), parámetros dinámicos según la máquina y configuración de *hatch*.
- Validaciones técnicas centralizadas en el backend, con acumulación unificada de errores.
- Carga, validación, almacenamiento, reordenamiento y reemplazo de fotografías.
- Edición descriptiva y técnica, eliminación lógica y detección de modificaciones técnicas.
- Versionado de revisiones: los cambios en parámetros, *hatch* o fotografías generan una nueva revisión que vuelve a moderación.
- Sección "Mis experiencias" con listado, detalle, envío, corrección y reenvío de experiencias rechazadas, mostrando el motivo de rechazo.

### Consulta pública

- Listado de experiencias aprobadas con vista de detalle técnico.
- Búsqueda parcial por nombre y filtros por material, tipo de trabajo y combinados.
- Las experiencias no aprobadas no son visibles para el público.

### Moderación y administración

- Bandeja de experiencias pendientes, detalle de revisión, aprobación y rechazo con motivo y observaciones.
- Registro de moderación con estado, decisión, fecha y administrador; trazabilidad e historial de revisiones.
- Panel administrativo con listado de usuarios, listado de experiencias por estado de moderación y acciones administrativas básicas.
- Gestión de categorías (materiales y tipos de trabajo): alta, modificación, activación y desactivación, preservando las relaciones existentes.
- Carga inicial reproducible e idempotente de catálogos y datos de demostración.

### Asistente de IA

- Asistente conversacional con estrategia RAG sobre experiencias aprobadas de la comunidad.
- Capa desacoplada de proveedores: Ollama en local y Gemini como alternativa, con contingencia ante indisponibilidad.
- Índice de embeddings de experiencias aprobadas, actualizado automáticamente al moderar.
- Criterio de relevancia calibrado, detección de información insuficiente, respuesta a consultas fuera de tema y validación de valores técnicos en las respuestas.
- Interpretación de intenciones, contexto conversacional y aclaraciones dinámicas.
- Interfaz con bienvenida, preguntas sugeridas, advertencia permanente, diferenciación visual del tipo de respuesta y experiencias de respaldo citadas.
- Protección de credenciales, exclusión de datos personales en los envíos al servicio externo y límite de consultas por usuario.

### Interfaz

- Landing pública en español con información general, trabajos, materiales y sección "Quiénes somos".
- Identidad visual unificada y rediseño de las interfaces pública y autenticada (Livewire 4, Flux UI, Tailwind CSS 4).
- Navegación base y vistas responsive; localización completa al español y visualización de fechas en la zona horaria local.

### Infraestructura

- Entorno de desarrollo con Docker y Laravel Sail (PHP 8.4, MySQL 8.4), con perfil opcional de GPU para Ollama.
- Cola de trabajos y tareas programadas mediante el scheduler (compatible con cron en hosting compartido).
- Integración continua en GitHub Actions: auditoría de dependencias, análisis estático, estilo de código y suite de pruebas con Pest.
- Versionado semántico con `CHANGELOG.md` y workflow `release.yml` que publica la release de GitHub al subir una etiqueta `vX.Y.Z`; Dependabot apunta a `develop`.
- Documentación de contratos HTTP, módulo de IA, seguridad en producción y datos de demostración en `docs/`.

[Sin publicar]: https://github.com/RivLaura/laserhub/compare/v1.0.0...develop
[1.0.0]: https://github.com/RivLaura/laserhub/releases/tag/v1.0.0
