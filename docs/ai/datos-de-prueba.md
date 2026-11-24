# Datos de prueba para la IA (SCRUM-202)

`AiExperienceSeeder` carga experiencias controladas, en todos los estados, para las pruebas del módulo de IA y para la demostración. Sirven para verificar que el asistente use como conocimiento **solo las experiencias aprobadas, con su revisión vigente aprobada**.

Todo se crea con las Actions del dominio (crear, cargar parámetros y Hatch, subir la foto, enviar, aprobar, rechazar, corregir, modificar y eliminar), con las mismas validaciones y autorizaciones que en la aplicación. El seeder también carga los catálogos (`AiCatalogSeeder`: tecnologías, máquinas, software, materiales base y tipos de trabajo) y los roles (`RolePermissionSeeder`). No crea categorías (SCRUM-136).

> Los parámetros técnicos son ilustrativos para pruebas y **no son configuraciones recomendadas** (igual que la sección 8.3 del informe).

## Escenarios

| Escenario | Experiencias | Estado esperado | ¿La IA puede usarla? |
|---|---|---|---|
| a. Aprobadas | Madera de pino (diodo), acrílico (CO2), cuero (CO2), acero inoxidable (fibra, con Hatch), MDF (CO2), vidrio (CO2), cartón (diodo, sin máquina), pizarra (CO2) y vidrio borosilicato (UV, sin máquina, con Hatch) | `approved`, versión 1 aprobada | Sí |
| b. Rechazada y corregida | Cerámica (bizcocho): la versión 1 se rechazó por falta de precauciones de seguridad y la 2 se aprobó | `approved`, versión 2 | Sí, **solo la versión 2** |
| c. Pendientes enviadas | Papel kraft y madera de bambú | `pending`, enviadas sin decisión | No |
| d. Borrador | Acrílico 5 mm | `pending`, sin enviar | No |
| e. Rechazadas | Goma EVA ("Faltan parámetros de velocidad") y aluminio anodizado ("La foto no corresponde al resultado") | `rejected` | No |
| f. Aprobada y modificada | Madera de haya: la versión 1 se aprobó; la 2 cambia la potencia del 20 % al 30 % y está enviada | `pending`, versión 2 | No (la experiencia volvió a pendiente) |
| g. Aprobada y eliminada | Acrílico espejado | `approved`, eliminada lógicamente | No |

Para probar "material sin experiencias": **no hay experiencias de Corcho ni de Tela**, y Goma tiene solo una rechazada.

## Usuarios demo

| Usuario | Correo | Rol |
|---|---|---|
| Autora Demo IA | `autora.ia@comunidad-laser.test` | usuario |
| Autor Segundo IA | `autor2.ia@comunidad-laser.test` | usuario |
| Moderador Demo IA | `moderador.ia@comunidad-laser.test` | administrador |

Todos tienen el correo verificado y la contraseña `password` (la misma convención que `UserFactory`). Son datos de prueba locales: el seeder no se ejecuta en producción.

## Comandos

```bash
# Cargar solo los datos de IA (no borra nada)
./vendor/bin/sail artisan db:seed --class=AiExperienceSeeder

# Recrear toda la base (BORRA todos los datos locales). En el entorno local,
# DatabaseSeeder también llama a AiExperienceSeeder.
./vendor/bin/sail artisan migrate:fresh --seed
```

El seeder es idempotente: si la autora demo ya tiene experiencias, no crea nada y avisa *"Los datos de prueba de IA ya existen; usá migrate:fresh --seed para recrearlos"*. Al terminar muestra una tabla con el título, el material, la tecnología, el estado y la versión vigente de cada experiencia.

Las fotos se guardan en el disco privado `experience_photos`.

## Créditos de las fotos

Las 8 fotos de `database/seeders/images/` son de Wikimedia Commons, con licencias CC BY, CC BY-SA o de dominio público, y se usan sin modificaciones. Autoría y licencia de cada una: [CREDITOS.md](../../database/seeders/images/CREDITOS.md). Ilustran el tipo de trabajo; no son el resultado exacto de cada experiencia.
