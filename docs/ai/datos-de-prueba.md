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

Los correos usan el dominio reservado `.test`, que no puede recibir correo real. El seeder crea las cuentas verificadas y con su rol, **solo si no existen**.

**Contraseña:** no está escrita en el código ni en este documento.
- Si definís `AI_DEMO_PASSWORD` en tu `.env` local (ver `.env.example`), los tres usuarios usan esa contraseña. Tiene que tener al menos 12 caracteres y no puede ser `password`; si no cumple, el seeder aborta sin escribir nada.
- Si la dejás vacía, el seeder genera una aleatoria de 20 caracteres y la muestra **una sola vez** en la consola. No se guarda en ningún lado: anotala o definí `AI_DEMO_PASSWORD` antes de cargar.

## Seguridad

- **Solo local y testing.** `AiExperienceSeeder` tiene una lista de entornos permitidos (`ALLOWED_ENVIRONMENTS = ['local', 'testing']`). En cualquier otro (producción, staging, etc.) avisa y no escribe nada: ni roles, ni catálogos, ni usuarios, ni experiencias. `DatabaseSeeder` no lo llama (SCRUM-224): se carga a mano con `db:seed --class=AiExperienceSeeder`.
- **Nunca modifica una cuenta existente.** No verifica correos, no asigna roles y no cambia contraseñas de cuentas que ya estaban. Si un correo demo ya existe y no es parte de una carga demo completa anterior (sin verificar, sin el rol, con otro rol o sin las experiencias demo), aborta con *"La cuenta X ya existe y no fue creada por este seeder; no se modifica"* sin escribir nada.
- **Credenciales solo locales.** La contraseña demo vale solo para tu base local y no se versiona.
- **No copies una base local con datos demo** a un entorno compartido, de staging o de producción: llevaría usuarios con credenciales conocidas y experiencias ilustrativas.
- **Los datos son ilustrativos** y no deben formar parte de la base de conocimiento real del asistente: sirven solo para pruebas y demostración.
- **Todo o nada.** Los usuarios demo, sus roles y todos los escenarios se crean en una sola transacción. Si algo falla, no queda nada, tampoco las fotos en el disco.

## Comandos

Desde SCRUM-224, `DatabaseSeeder` carga solo los roles y los catálogos funcionales, no los datos demo. El flujo completo, en este orden:

```bash
# 1. Recrear toda la base (BORRA todos los datos locales): roles y catálogos.
./vendor/bin/sail artisan migrate:fresh --seed

# 2. Cargar los datos de prueba de IA (no borra nada).
./vendor/bin/sail artisan db:seed --class=AiExperienceSeeder

# 3. Generar los embeddings de las experiencias publicables (SCRUM-192).
#    Requiere un proveedor de IA disponible (ver docs/ai/embeddings.md).
./vendor/bin/sail artisan ai:embeddings:generate
```

Si la base ya tiene lo del paso 1, alcanza con los pasos 2 y 3.

El seeder es idempotente y compara contra la carga completa esperada (el título, el estado y si está eliminada cada una de las 17 experiencias demo):

- Si no hay ningún dato demo, crea todo.
- Si ya está la carga completa, no hace nada y avisa *"Los datos de prueba de IA ya existen; usá migrate:fresh --seed y después db:seed --class=AiExperienceSeeder para recrearlos"*.
- Si hay una carga parcial o inconsistente, aborta con *"Carga demo incompleta: …; usá migrate:fresh --seed y después db:seed --class=AiExperienceSeeder"*.

Los embeddings no los genera el seeder: con los datos ya cargados, `ai:embeddings:generate` vectoriza las 10 publicables.

Al terminar una carga muestra una tabla con el título, el material, la tecnología, el estado y la versión vigente de cada experiencia.

Las fotos se guardan en el disco privado `experience_photos`.

## Créditos de las fotos

Las 8 fotos de `database/seeders/images/` son de Wikimedia Commons, con licencias CC BY, CC BY-SA o de dominio público, y se usan sin modificaciones. Autoría y licencia de cada una: [CREDITOS.md](../../database/seeders/images/CREDITOS.md). Ilustran el tipo de trabajo; no son el resultado exacto de cada experiencia.
