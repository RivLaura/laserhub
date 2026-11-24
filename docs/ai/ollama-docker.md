# Ollama en Docker (SCRUM-155)

Guía breve para levantar Ollama dentro del entorno de Laravel Sail. La documentación completa del módulo de IA se hace en SCRUM-204.

Todos los comandos se ejecutan desde la raíz del proyecto, en Ubuntu 24.04 (WSL) o en Linux Mint.

## Qué se levanta

Con el profile `ollama` activo, `compose.yaml` agrega dos servicios:

| Servicio | Función |
| --- | --- |
| `ollama` | Servidor Ollama (`ollama/ollama:0.40.17`). Laravel lo alcanza en `http://ollama:11434` dentro de la red `sail`. Desde el host queda publicado en `localhost:11435`, que solo sirve para pruebas manuales. |
| `ollama-init` | Descarga `OLLAMA_CHAT_MODEL` (por defecto `llama3.2`) y `OLLAMA_EMBED_MODEL` (por defecto `nomic-embed-text`) y termina. Si los modelos ya están en el volumen, termina en pocos segundos. |

Los modelos se guardan en el volumen `sail-ollama`, así que no se vuelven a descargar al reiniciar los contenedores.

**Por qué es opcional:** Ollama necesita varios GB de disco y de RAM. Sin el profile, `./vendor/bin/sail up -d` levanta solo `laravel.test` y `mysql`, igual que antes. Los equipos con pocos recursos usan Gemini (SCRUM-172).

## Perfiles de uso

Copiar el bloque `ASISTENTE IA — OLLAMA` de `.env.example` al `.env` local y elegir uno de estos perfiles.

### a) Con GPU NVIDIA

Requisitos:

- **Windows:** Docker Desktop con WSL2 y el driver NVIDIA actualizado en Windows. No hay que instalar drivers dentro de Ubuntu.
- **Linux:** driver NVIDIA y [nvidia-container-toolkit](https://docs.nvidia.com/datacenter/cloud-native/container-toolkit/latest/install-guide.html) configurado para Docker.

Comprobar que Docker ve la GPU:

```bash
docker run --rm --gpus all ubuntu nvidia-smi
```

En `.env`:

```env
COMPOSE_PROFILES=ollama
COMPOSE_FILE=compose.yaml:compose.gpu.yaml
OLLAMA_URL=http://ollama:11434
```

Levantar:

```bash
./vendor/bin/sail up -d
```

### b) Solo CPU

En `.env`:

```env
COMPOSE_PROFILES=ollama
OLLAMA_URL=http://ollama:11434
OLLAMA_TIMEOUT=300
```

No se define `COMPOSE_FILE`. Levantar con:

```bash
./vendor/bin/sail up -d
```

Con CPU las respuestas pueden tardar decenas de segundos, por eso conviene subir `OLLAMA_TIMEOUT`.

### c) Sin Ollama (Gemini)

No definir `COMPOSE_PROFILES` ni `COMPOSE_FILE`. `./vendor/bin/sail up -d` levanta solo `laravel.test` y `mysql`. El asistente se configura con `AI_PROVIDER=gemini` (SCRUM-172). Ver [Credenciales de Gemini](credenciales-gemini.md).

Para usar Ollama como respaldo de Gemini y demostrar la contingencia: [contingencia.md](contingencia.md).

## Verificación

Estado de los servicios. `ollama` debe estar `healthy` y `ollama-init` debe haber terminado con `Exited (0)`:

```bash
./vendor/bin/sail ps -a
```

Descarga de modelos. La última línea debe ser `Modelos listos: ...`. La primera vez tarda varios minutos y el log muestra muchas líneas de progreso:

```bash
./vendor/bin/sail logs ollama-init | tail -3
```

Modelos disponibles, vistos desde Laravel:

```bash
./vendor/bin/sail exec laravel.test curl -s http://ollama:11434/api/tags
```

Prueba de chat:

```bash
./vendor/bin/sail exec laravel.test curl -s http://ollama:11434/api/generate \
  -d '{"model":"llama3.2","prompt":"Decí hola en una palabra","stream":false}'
```

### Comprobar que usa la GPU

Al arrancar, Ollama informa el dispositivo de cómputo detectado:

```bash
./vendor/bin/sail logs ollama | grep "inference compute"
```

Con GPU aparece `library=CUDA` y el nombre de la placa, por ejemplo:

```text
msg="inference compute" ... library=CUDA ... description="NVIDIA GeForce RTX 3060 Ti" ... total="8.0 GiB"
```

Sin GPU aparece `library=cpu`. Con un modelo cargado, la columna `PROCESSOR` debe decir `100% GPU`:

```bash
./vendor/bin/sail exec ollama ollama ps
```

### Verificar desde Laravel

El comando `ai:ping` (SCRUM-156) muestra el proveedor, si está configurado y si tiene los modelos instalados, y hace una prueba de chat. Nunca muestra URLs ni claves. Termina con código 0 si el chat respondió y con 1 si no.

```bash
./vendor/bin/sail artisan ai:ping
./vendor/bin/sail artisan ai:ping --provider=ollama --warm
```

Salida esperada:

```text
Proveedor: ollama
Configurado: sí
Disponible: sí (Modelos disponibles.)
Precarga de modelos: 17063 ms
Chat: OK (445 ms)
```

`--warm` precarga el modelo de chat y el de embeddings con un tiempo de espera propio (`OLLAMA_WARMUP_TIMEOUT`, 300 s por defecto).

**Arranque en frío.** Tiempos medidos con una RTX 3060 Ti y `llama3.2`:

| Situación | Primera respuesta |
| --- | --- |
| Primera carga después de iniciar Docker (el modelo se lee del disco) | 104 a 136 s |
| Después de `sail restart ollama` | ~17 s |
| Modelo ya cargado (dentro de `OLLAMA_KEEP_ALIVE`) | menos de 0,5 s |

La primera carga puede acercarse o superar `OLLAMA_TIMEOUT` (120 s). Por eso, después de `sail up`, conviene ejecutar una vez `./vendor/bin/sail artisan ai:ping --warm` antes de usar el asistente. Con CPU los tiempos son mayores.

## Recursos aproximados

| Elemento | Disco |
| --- | --- |
| Imagen `ollama/ollama:0.40.17` (incluye librerías CUDA) | ~8,5 GB |
| `llama3.2` (3B) | ~2,0 GB |
| `nomic-embed-text` | ~0,3 GB |
| **Total** | **~11 GB** |

RAM: se recomiendan 16 GB en total. Con los dos modelos cargados, Ollama usa unos 3 GB de RAM, o de VRAM si hay GPU. Con 8 GB de RAM no se recomienda activar Ollama.

La primera consulta después de levantar el contenedor puede tardar uno o dos minutos, porque el modelo se carga en memoria. Después queda cargado durante `OLLAMA_KEEP_ALIVE` (30 minutos por defecto) y las respuestas con GPU tardan menos de un segundo.

## Apagar y liberar espacio

Detener los contenedores. Con el profile definido en `.env`, también se detiene Ollama:

```bash
./vendor/bin/sail down
```

Borrar los modelos descargados. Antes hay que ejecutar `sail down`:

```bash
docker volume rm comunidad-laser_sail-ollama
```

Borrar la imagen:

```bash
docker image rm ollama/ollama:0.40.17
```

Para dejar de usar Ollama sin borrar nada, comentar `COMPOSE_PROFILES` y `COMPOSE_FILE` en `.env`.

## Problemas frecuentes

**Puerto ocupado (`Bind for 0.0.0.0:11435 failed: port is already allocated`)**
Cambiar `FORWARD_OLLAMA_PORT` en `.env`, por ejemplo a `11436`. No afecta a Laravel, que usa el puerto interno `11434`.

**`could not select device driver "nvidia" with capabilities: [[gpu]]`**
Docker no tiene acceso a la GPU. En Windows, actualizar el driver NVIDIA y Docker Desktop, y verificar que WSL2 esté activo. En Linux, instalar y configurar nvidia-container-toolkit (`sudo nvidia-ctk runtime configure --runtime=docker` y reiniciar Docker). Si no hay GPU NVIDIA, quitar `COMPOSE_FILE` del `.env` (perfil b).

**`model "llama3.2" not found`**
`ollama-init` no terminó o falló, por ejemplo por un corte de red. Revisar `./vendor/bin/sail logs ollama-init` y reintentar con:

```bash
./vendor/bin/sail up -d ollama-init
```

Si se cambió `OLLAMA_CHAT_MODEL` u `OLLAMA_EMBED_MODEL`, volver a levantar para que se descargue el modelo nuevo.

**Timeouts con CPU**
Subir `OLLAMA_TIMEOUT` (por ejemplo a `300`). Si sigue siendo lento, usar Gemini (perfil c).

**Laravel no alcanza Ollama (`Could not resolve host: ollama`)**
El profile no está activo. Revisar `COMPOSE_PROFILES=ollama` en `.env` y que `./vendor/bin/sail ps` liste `ollama`. Con un Ollama nativo instalado en el host, usar `OLLAMA_URL=http://host.docker.internal:11434`.
