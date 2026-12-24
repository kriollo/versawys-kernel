# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/); versionado [SemVer](https://semver.org/lang/es/).

## [Sin publicar]

## [4.2.2] - 2026-12-24

### Corregido
- **Explorador de Redis:** un valor `0` se mostraba vacío y la memoria de cada clave nunca aparecía (llamaba a un método que PhpRedis no tiene). Suite `RedisExplorerTest`, que corre con `VERSA_TEST_REDIS=host:puerto` (Redis desechable).

## [4.2.1] - 2026-12-24

### Corregido
- **El código del ingreso va a la dirección real del panel** (`pedirCodigo.ts`). Usaba `/admin` fijo: con `admin.custom_url` y `/admin` oculto, quien activaba la verificación no podía entrar. Un proyecto que ya lo publicó repite `app:kernel:publish --dos-pasos --force`.

## [4.2.0] - 2026-12-24

### Seguridad
- **Versiones mínimas sin fallas conocidas:** `symfony/mailer` y `symfony/mime` 7.4.27 / 8.2.2, y `twig/twig` 3.32.1. Las anteriores tienen avisos de seguridad publicados.

### Agregado
- **Verificación en dos pasos, opcional por usuario.** El proyecto la ofrece con `auth.dos_pasos: true` y cada usuario la activa en su perfil con una app de códigos (TOTP, RFC 6238). Trae los códigos de recuperación, el rescate por un administrador y las pantallas (`app:kernel:publish --dos-pasos`). Clases `DosPasos`, `DosPasosController` y trait `IngresoDosPasos`; pasos en UPGRADE.md. `auth.dos_pasos_nombre` es la marca que muestra la app de códigos. Apagar la clave solo impide activarla: a quien ya la tiene se le sigue pidiendo el código.
- **Dependencia `chillerlan/php-qrcode`** para el QR de la activación.
- **`customTableSimple` ordena por columna** desde el encabezado: montos (`$1.234`), decimales, fechas `dd-mm-aaaa` y períodos («Noviembre 2026») por su valor; las celdas vacías van al final. Una columna `{ field, title, ordenarPor }` se ordena por otro campo. En el celular (tarjetas) la columna se elige en «Ordenar por».

### Cambiado
- **`customTable` y `customTableSimple` al día con los proyectos** (`resources/vue`): tarjetas en el celular, acceso con teclado (región con nombre), 10 filas por página por defecto, encabezado claro y paginación oculta sin datos. Antes, `app:kernel:publish --tablas --force` reemplazaba las tablas nuevas de un proyecto por una versión anterior.
- **Requisito de `customTableSimple`:** el proyecto debe definir `PAGINATION.MIN_FILAS_BARRA` (`5`) en `src/dashboard/js/constants.ts`; sin ella, la barra de búsqueda no aparece.

## [4.1.10] - 2026-12-21

### Seguridad
- **Los comodines de `filter` se buscan literales.** `getParamsPaginate` arma el LIKE con `ESCAPE '!'` y escapa `!`, `%` y `_` del texto del cliente: antes `filter=%` devolvía todo el listado (y forzaba el scan completo) y `_` actuaba de comodín de un carácter. No era inyección (el valor siempre iba ligado), pero ampliaba la búsqueda sin querer. De paso, en PostgreSQL un texto terminado en `\` ya no responde 500 (`\` era el escape por defecto del LIKE): ahora se busca literal.
- **`allowedFilters` acepta el tipo del valor.** Una entrada puede ser `['column' => 'tabla.col', 'type' => 'bool']` (también `int`, `float` o `string`): el valor se convierte y uno inválido se descarta antes de llegar al motor. Antes, `externalFilters=status=no-boolean` contra una columna booleana de PostgreSQL terminaba en un 500 genérico.
- **Lista blanca de orden por listado.** `getParamsPaginate` acepta `allowedOrder`: las columnas fuera de ella caen al orden por defecto. Vacía mantiene el comportamiento anterior (cualquier identificador salvo los de nombre sensible), así que no cambia nada para quien no la pase. La lista solo filtra el orden que manda el cliente: `orderDefault` lo escribe el programador y no necesita estar en ella (sigue validándose como identificador).

### Pruebas
- `GlobalControllersTest`: filtros externos permitidos, tipo declarado, lista blanca de orden y escape de comodines del LIKE.

## [4.1.9] - 2026-12-20

### Cambiado
- **`.htaccess` del esqueleto: JS y CSS se revalidan siempre.** Los nombres de los módulos no llevan hash y los imports entre ellos van sin `?v=`, así que la caché de 1 semana podía mezclar módulos viejos y nuevos tras compilar (navegador y proxy como Cloudflare). Ahora JS/CSS llevan `Cache-Control: no-cache` (304 vía ETag), como ya usaban versaWYS, versaWYSDTE y versaREMUNE; `app:kernel:publish` deja de reportarlo como diferencia en esos proyectos.

## [4.1.8] - 2026-12-11

### Agregado
- **Los errores fatales también llegan a `app/errors.php`.** Memoria agotada, tiempo máximo de ejecución y demás errores fatales (los típicos de un servidor sobrecargado) solo quedaban en el log: `handleShutdown` no pasaba por el reportero de la aplicación. Ahora le entrega un `ErrorException` con el mensaje, el archivo, la línea y el `memory_limit` original, después de darle 32 MB de margen para que pueda registrar (p. ej. una incidencia en la base). Suite `ErrorHandlerTest::testUnErrorFatalTambienLlegaAAppErrorsPhp`, con un fatal real en un subproceso.

## [4.1.7] - 2026-12-10

### Seguridad
- **Aislamiento de sesión entre apps que comparten host.** El nombre de la cookie JWT (`session.user_cookie.token_name`, default histórico `tknHash`) y de la cookie de sesión PHP (`session.user_cookie.session_name`, default `PHPSESSID`) ahora son configurables por app vía `Session::tokenCookieName()` / `Session::sessionCookieName()`. Las cookies ignoran el puerto: dos apps en `localhost` con puertos distintos (o subdominios del mismo dominio) compartían ambos nombres, el login de una pisaba la cookie de la otra y, validada con otra `session.key`, la sesión se percibía cerrada. Cada app debe declarar nombres propios; los consumidores que lean la cookie directamente deben usar `Session::tokenCookieName()` en vez del literal. Suite `SessionCookieTest`.

## [4.1.5] - 2026-12-07

### Seguridad
- El scaffolder (`Scaffold::vars()`, usado por `module/request/job/test/factory/cron`) no validaba el nombre recibido por CLI: uno con `;`, comillas o separadores generaba clases y rutas con errores de sintaxis PHP en silencio, y nombres con `../` producían rutas inesperadas. Ahora se exige un identificador StudlyCase puro y se rechaza con `InvalidArgumentException` antes de escribir cualquier archivo (suite `ScaffoldNameInjectionSecurityTest`). La tabla ya era segura en runtime: VersaORM escapa identificadores (`quoteIdentifier`).

## [4.1.4] - 2026-12-07

### Corregido
- El `Permissions-Policy` por defecto incluía `bluetooth=()`, feature que Chrome ya no reconoce y reporta como error en consola («Unrecognized feature: 'bluetooth'»). Se retira del default (los proyectos que lo copiaron a su `config.json` deben quitarlo también).

## [4.1.3] - 2026-12-07

### Corregido
- El servidor de desarrollo (`routerServe.php`) no servía archivos `.webmanifest`: la extensión no estaba en la whitelist de estáticos y el manifest PWA caía al router de la app (404). Agregada a `$allowedExtensions`.

## [4.1.2] - 2026-12-07

### Corregido
- Test de `RateLimitTest` para la exclusión de webhooks del limitador global: usaba `ReflectionClass` sin calificar dentro del namespace de pruebas y erraba. (El 4.1.1 salió con ese test roto; el código del Router no cambia.)

## [4.1.1] - 2026-12-07

### Corregido
- El rate-limit global por IP del `Router` (100/min sobre toda URL con `/api/`) cortaba los webhooks entrantes (`/api/wh/...`), que ya tienen su propio límite por troncal e IP: las ráfagas legítimas de un proveedor compartían el bucket global y recibían 429. Ahora `shouldApplyGlobalRateLimit()` excluye el ingreso de webhooks.

## [4.1.0] - 2026-12-07

### Seguridad
- `Loggin::redact()` también enmascara los identificadores personales directos del contexto (`sender_id`, `telefono`, `phone`, `celular`, `rut`): quedan solo los últimos 4 caracteres. Además, la URI de las entradas de error y de `Loggin::request()` pasa por `redactarUri()`: los segmentos largos de la ruta (tokens de empresa/troncal) y los parámetros sensibles de la query ya no llegan al log.

### Agregado
- `RedisExplorer`: explorador de Redis para el panel de administración (SCAN paginado por patrón/tipo, valor tipado con los JSON ya decodificados, borrado puntual de claves) sobre la conexión de `RedisModel`, pensado para las vistas tipo RedisInsight dentro de las herramientas de framework de cada proyecto.

### Corregido
- `MailSender::embedImage` fija el Content-ID exacto que referencia el HTML cuando el id trae dominio (`cid:empresa@dominio`, con `DataPart::setContentId()`): antes se generaba uno aleatorio `@symfony` y las referencias con dominio no coincidían, por lo que el logo llegaba roto en el cliente de correo. Los ids sin dominio (`cid:logo`) mantienen la reescritura automática de Symfony. Además, los correos HTML/Twig ahora llevan su parte de texto plano (multipart/alternative) generada desde el HTML.

## [4.0.1] - 2026-12-05

### Corregido
- `Container::call()` llama a un método estático (por ejemplo, un middleware estático) sin objeto: PHP 8.6 declara obsoleto pasarle uno a `ReflectionMethod::invokeArgs()`, y una aplicación cuyas pruebas convierten los avisos en excepciones respondía 500.

## [4.0.0] - 2026-12-03

### Cambiado
- **PHP 8.4 como mínimo** (antes 8.3); la CI prueba 8.4, 8.5 y 8.6. Es el único cambio: la API es la misma de 3.17.8. Para actualizar, el proyecto pide `"versawys/kernel": "^4.0"` y `"php": ">=8.4"`. La instalación, `app:check:deploy` y el arranque avisan si el servidor tiene una versión anterior.

## [3.17.8] - 2026-12-03

### Corregido
- **`VersaORMModel::orm()` fallaba si aún no se había construido ningún modelo** ("VersaORM no inicializado"), aunque el arranque ya hubiera conectado el ORM y registrado la conexión en `VersaModel`. Pasaba en servicios que lo llaman al comienzo de la petición, como una transacción o una consulta de solo lectura (`orm()->readOnly(...)`). Ahora usa esa conexión.

## [3.17.7] - 2026-12-02

### Seguridad
- **Versiones mínimas sin vulnerabilidades conocidas**: `symfony/mailer` ^7.4.24 o ^8.1.12, por CVE-2026-133751 y CVE-2026-133755 (un intermediario podía saltarse `require_tls` o inyectar respuestas justo después de STARTTLS). Y `twig/twig` ^3.31.1, por CVE-2026-133764 y otros avisos del sandbox. Un proyecto ya no puede resolver las versiones afectadas con este kernel.

## [3.17.6] - 2026-12-02

Igual a 3.17.5: el tag se publicó por error sobre ese commit. Usar 3.17.7.

## [3.17.5] - 2026-12-02

### Corregido
- **La portada respondía 404 con cualquier parámetro**: `/?utm_source=…`, `/?gclid=…`, `/?fbclid=…` o `/#planes`. `SecurityUtils::validateAndCleanUrl` quitaba la barra inicial antes de separar la consulta, `parse_url` no encontraba ruta en `?utm_source=x` y la consulta quedaba como ruta. Solo pasaba en `/`: las demás rutas sí tenían un tramo que `parse_url` reconocía. Ahora la consulta y el fragmento se cortan antes de normalizar.

### Seguridad
- **`config:init` genera `crypt.key`**, aparte de `session.key`. Sin ella, `Crypt` deriva su clave de `session.key`, y rotar esa clave (por ejemplo, para cerrar todas las sesiones) dejaba ilegible todo lo cifrado.
- **`app:check:deploy` avisa si falta `crypt.key`** (advertencia en producción) y la marca como crítica si no es base64 de al menos 32 bytes. Para un proyecto que ya tiene datos cifrados: `crypt.key` = base64 de la `session.key` actual. Así lo ya cifrado se sigue leyendo y `session.key` queda libre para rotarse.

## [3.17.4] - 2026-11-26

### Corregido
- **Las imágenes embebidas llegaban como adjunto y no en el cuerpo del correo.** `MailSender` les fijaba un Content-ID propio (`logo@symfony`) mientras el HTML las pedía como `cid:logo`: no coincidían y Gmail u Outlook mostraban el logo como archivo adjunto. Ahora se embeben por nombre (`embedFromPath`) y Symfony enlaza el `cid:` del HTML con su imagen. Un `id` con dominio de versiones anteriores se sigue aceptando.

## [3.17.3] - 2026-11-25

### Seguridad
- **El cuerpo JSON se decodificaba sin tope de tamaño ni de anidación**, en toda petición y antes del límite de peticiones (el `Request` se arma al arrancar). Un cuerpo enorme gastaba CPU y memoria aunque la ruta no existiera o exigiera sesión. Ahora se mide antes de decodificar: sobre `max_json_bytes` (2 MB por omisión; `0` lo desactiva) responde **413** sin enrutar. Un JSON inválido o con más de 64 niveles responde **400**, en vez de convertirse en silencio en `[]`.
- **PUT, PATCH y DELETE decodificaban el JSON dos veces** (validar y luego decodificar): ahora una sola.

## [3.17.2] - 2026-11-25

### Corregido
- **Las pruebas escribían en el `Storage` del proyecto.** `TestDatabase::boot()` llevaba los logs, Twig y el límite de peticiones a la carpeta temporal de la corrida, pero no `storage.root`: los XML, PDF y respaldos de las pruebas quedaban en `versaWYS/storage`. Como la base de prueba reinicia los id en cada corrida, una prueba podía leer el archivo que dejó otra corrida para el mismo id, y sobrescribir los de desarrollo. Ahora `storage.root` también es la carpeta de la corrida, que se borra al terminar.
- **`getParamsPaginate()` declara la forma exacta de lo que devuelve** (`page`, `per_page`, `filtro`, `order`, `externalFilters`, `limit`, `filter`, `bindings`, `allParams`, `offset` y `limitNumber`), en vez de `array<string, mixed>`. Los analizadores estáticos ya no marcan cada uso como índice posiblemente indefinido.

## [3.17.1] - 2026-11-23

### Seguridad
- **El límite de peticiones podía reiniciarse con tráfico simultáneo.** La limpieza leía los contadores sin bloqueo: si uno se estaba reescribiendo lo veía vacío, lo daba por corrupto y lo borraba. Con eso, una ráfaga podía saltarse los límites de la API y del login. La limpieza ahora respeta el bloqueo, no toca un contador en uso y una petición ya no cuenta sobre un archivo borrado.

## [3.17.0] - 2026-11-23

### Añadido
- **Una sola versión de `customTable` y `customTableSimple`** en `resources/vue`, para todos los proyectos. `php versaCLI app:kernel:publish --tablas` muestra en qué difiere la copia del proyecto y `--force` la reemplaza. Van aparte de los archivos base porque `src/` no se despliega y la revisión del servidor no debe exigirlas.
- **`customTable` reúne lo que cada proyecto tenía por separado:** menú de tres puntos con secciones (`menu` en cada botón), `altoFijo`, alto automático, `orderDirection`, evento `rowDblClick`, tipos `date` y `number`, estados propios del proyecto y visor de archivos opcional (`window.versaAbrirArchivo`).
- **`window.AppConfig.tabla`** configura por proyecto los valores por omisión y el comportamiento (`perPage`, `smallLine`, `botonesEnFila`, `recargarAlFiltrar`, `dobleClicAccion`, `montosDerecha`, `altoAutomatico`, `accionesFijas`, `textoSobreMarca`, `estados`), sin cambiar el componente.
- `customTableSimple` adopta el estilo de `customTable`.

### Corregido
- **El menú lateral quedaba detrás del encabezado de la tabla:** ambos usaban `z-20`. El contenedor de la tabla ahora aísla sus capas.
- **Una búsqueda con `&` o `#` rompía la consulta:** los parámetros van codificados.
- **Una respuesta lenta podía reemplazar a una búsqueda más nueva:** solo se aplica la última petición.
- Limpiar la búsqueda vuelve a la primera página, el check de la cabecera refleja la página visible y el indicador de exportación ya no queda activo si la exportación falla.
- Las columnas con `visible: false` se exportan, pero ya no se dibujan.
- Las flechas de posición permiten mover una fila entre páginas.

## [3.16.1] - 2026-11-23

### Corregido
- **Avisos de obsolescencia en PHP 8.5.** Se quitan `curl_close()` del cliente HTTP y `ReflectionProperty::setAccessible()` de `VersaORMModel`: no hacen nada desde PHP 8.0 y 8.1, y el kernel exige 8.3.

### Cambiado
- Dependencias al día: `twig/twig` 3.31, `egulias/email-validator` 4.0.5, `revolt/event-loop` 1.1, `phpstan/phpstan` 2.3.7, `phpstan/phpstan-strict-rules` 2.1.2, `carthage-software/mago` 1.61, `rector/rector` 2.8.5, `laravel/pint` 1.32.3 y `friendsofphp/php-cs-fixer` 3.95.32.
- **Versiones mínimas de producción:** `twig/twig` ^3.31, `firebase/php-jwt` ^7.2.2 y `symfony/mailer` ^7.4.22 || ^8.1.10 (la rama 7 se mantiene para PHP 8.3).
- **PHPUnit 13 en PHP 8.4 y 8.5.** La restricción es `^12.5.45 || ^13.4.8` porque PHPUnit 13 exige PHP 8.4 y el kernel sigue soportando 8.3.

## [3.16.0] - 2026-11-20

### Corregido
- **`min` y `max` de un campo numérico medían el largo del texto, no el valor.** Con `int|min:1`, `0` y `-5` pasaban (miden 1 y 2 caracteres) y con `max:100`, `101` también: un monto de pago, un límite o una página fuera de rango llegaban al controlador como válidos. Ahora, si el campo lleva `int`, `integer` o `numeric`, `min` y `max` comparan el valor; sin esas reglas siguen midiendo el largo del texto. Prueba: `ValidatorTest`.

### Seguridad
- **Una sesión que apunta a otra empresa termina.** La empresa en uso sale de la sesión (`empresa_id`), y lo único que impedía a un usuario no superadministrador operar en otra era que la ruta para cambiarla fuera solo del superadministrador. Ahora `checkSession` lo comprueba en cada petición: si la empresa de la sesión no es la de la cuenta, la sesión termina con el motivo `empresa_ajena`. El superadministrador sigue operando en la que elija. `GlobalMiddleware::blockedReason()` recibe la empresa de la sesión como segundo argumento (opcional). Prueba: `GlobalMiddlewareBloqueoTest`.

## [3.15.0] - 2026-11-19

### Añadido
- **`app/errors.php`: la aplicación recibe cada excepción no controlada.** Si el proyecto tiene ese archivo (un closure que recibe la `Throwable`, como `app/schedule.php`), `ErrorHandler` lo llama antes de responder, en producción y en debug, para llevarla a donde quiera (incidencias, avisos). Si el closure falla, la respuesta de error no cambia. Prueba: `ErrorHandlerTest`.

### Corregido
- **En producción las excepciones no controladas no quedaban en el log.** La respuesta rápida de producción contestaba «Error interno del servidor» sin registrar nada (solo el modo debug escribía el log), así que un error real se perdía sin rastro. Ahora queda en el log `ErrorHandler` con su clase, archivo, línea y traza.

## [3.14.0] - 2026-11-16

### Añadido
- **`php versaCLI serve` atiende varias peticiones a la vez.** El servidor integrado de PHP atendía de a una: mientras un video se descargaba, todo lo demás (otro video, la música, una API) quedaba en fila, y un editor de video en el navegador se trababa al entrar cada clip. Ahora levanta varios procesos (`PHP_CLI_SERVER_WORKERS`): uno por núcleo, hasta 8; `--workers=N` elige la cantidad y un `PHP_CLI_SERVER_WORKERS` ya definido se respeta. En Windows, donde PHP no lo soporta, sigue con uno. Prueba: `DevServerTest`.

### Corregido
- **El servidor de desarrollo no servía audio ni video por rangos.** El servidor integrado de PHP ignora `Range` y responde siempre el archivo entero, así que el navegador no podía saltar a la mitad de un video o una canción (se quedaba cargando y el audio raspaba). `routerServe.php` sirve ahora `mp4`, `webm`, `mp3`, `wav`, `m4a` y `ogg` con `Accept-Ranges`: `206` con el trozo pedido (`inicio-fin`, `inicio-` o `-sufijo`), `416` si el rango no es válido. Prueba: `DevServerTest`.

### Seguridad
- **El servidor de desarrollo entregaba archivos de fuera del proyecto a través de un enlace simbólico** (el servidor integrado de PHP sigue los enlaces). Los medios se sirven solo si su ruta real queda dentro del proyecto; si no, `404`. Prueba: `DevServerTest`.

### Cambiado
- `src/versaTwig.php` y `tests/TwigTest.php` con el formato de mago (`composer check` fallaba en `mago fmt --dry-run` desde 3.13.7).

## [3.13.7] - 2026-11-10

### Corregido
- **Un deploy podía dejar en línea una plantilla Twig vieja.** Con la caché compartida entre releases (versaDeploy: `versaWYS/cache` en `shared/`), Twig nombra cada plantilla compilada por su ruta relativa a la carpeta del release, que es la misma en todos. `app:deploy:finish` limpia la caché, pero si en ese momento una petición todavía la atendía el release anterior, volvía a compilar la versión vieja con el mismo nombre; y en producción Twig no revisa si la plantilla cambió, así que quedaba hasta el próximo deploy. Ahora cada release compila en su propia subcarpeta de `twig.compiled_dir` (un hash de la ruta real de `templates_dir`), y `app:deploy:finish` sigue limpiándolas todas. Prueba: `TwigTest`.

## [3.13.6] - 2026-11-09

### Corregido
- **`app:check:deploy --production` fallaba en el primer despliegue** con «Sin permiso de escritura: versaWYS/cache/twig/.cache». Con la caché compartida entre releases (versaDeploy), `versaWYS/cache` existe pero vacía, y la revisión miraba solo la carpeta de arriba de la que falta, que tampoco existía. Ahora sube hasta la primera carpeta que existe y revisa esa: Twig crea las intermedias al renderizar. `app:deploy:finish` deja de fallar en un servidor nuevo. Prueba: `WritableCheckTest`.

## [3.13.5] - 2026-11-05

### Rendimiento
- **Una petición que no consulta la base no se conecta.** `OrmFactory::make()` lanzaba `SET TIME ZONE` (PostgreSQL) o `SET time_zone` (MySQL) al arrancar, y eso abría la conexión en todas las peticiones: `/up`, redirects, 404, páginas sin datos. Ahora la zona viaja como `session_timezone` y VersaORM la fija al abrir la conexión, en la primera consulta. Con PostgreSQL local, conectar (autenticación scram-sha-256) cuesta ~9 ms, casi todo el tiempo de `/up`. Exige VersaORM `^2.2.5`, que trae `session_timezone`.
- Un fallo de conexión ya no aparece al arrancar sino en la primera consulta. El modo debug sigue mostrando la causa probable y qué revisar: `OrmFactory::connectionError()` arma el mensaje y `ErrorHandler::isConnectionError()` reconoce el error, que VersaORM envuelve en el de la consulta. Prueba: `OrmFactoryTest`.

## [3.13.4] - 2026-11-04

### Rendimiento
- **La sesión se valida con una consulta en vez de dos.** En cada petición con sesión, `CacheUsers` comprobaba que sus datos siguieran vigentes con el usuario completo (con JOIN a la empresa) y con *todas* las empresas activas (`SELECT *` y `md5(serialize())`), que crece con la cantidad de empresas. Ahora usa una huella en una sola consulta agregada: `updated_at` del usuario y, de las empresas activas, conteo, suma de ids y último `updated_at`. Detecta lo mismo que antes, incluido otro administrador editando, activando o desactivando una empresa. Con SQLite local, el dashboard baja de 2.76 a 2.36 ms (p50) y una API con sesión de 1.58 a 1.30 ms; con la base en otro servidor se ahorra además un viaje de red por petición. Las sesiones abiertas recargan su caché una vez.
- **Twig se crea recién al renderizar.** Antes se construía en cada petición (cargar sus clases, extensiones y filtros), aunque la respuesta fuera JSON, un redirect o `/up`. `addGlobal()`, `addExtension()` y `addFilter()` se aplican al crearlo. La carpeta de caché de Twig también se revisa en ese momento.
- **`/up` no abre sesión.** Los monitores lo consultan cada pocos segundos y cada consulta escribía un archivo de sesión y respondía con una cookie. Solo GET y HEAD a `/up`; el resto de las rutas no cambia.
- `app:check:deploy --production` avisa si el autoloader de Composer no está optimizado (`composer install --no-dev --optimize-autoloader`): en el esqueleto, con el mapa de clases el dashboard y las APIs ganan entre 5 y 8 %.
- Medido con el esqueleto por HTTP (`php -S`, OPcache, SQLite, cliente y servidor en el mismo núcleo, mediana de tres rondas alternadas) contra la versión anterior: `/up` −22 %, API JSON con sesión −19 %, dashboard −9 %; login y 404 sin cambio medible (renderizan igual; el login varía entre corridas en las dos versiones). El arranque del kernel queda en unos 230 µs: configuración ~60 µs y rutas ~75 µs, que siguen sin justificar una caché (DECISIONS.md).
- Pruebas: `CacheUsersTest` cubre cada motivo de recarga (usuario, empresa editada, desactivada, cambio de empresas activas con el mismo conteo o la misma suma, menú, vencimiento, usuario borrado, huella que falla) y que la caché nunca guarde `password` ni `restore_token`. `TwigTest` comprueba que crear `versaTwig` no toca Twig ni la carpeta de caché y que lo agregado antes del primer render llega a la plantilla; `SessionCookieTest`, que solo GET/HEAD a `/up` se salta la sesión; `AutoloaderCheckTest`, la detección del mapa de clases. `CacheUsersPostgresTest` repite los casos en PostgreSQL con `VERSA_TEST_PG`: allí `estado` es boolean y un error en la consulta no se vería, solo dejaría de usarse la caché.

### Cambiado
- Herramientas de desarrollo al día: PHPUnit `^12.5` (13 exige PHP 8.4.1 y el kernel soporta 8.3), mago `^1.59`, PHPStan `^2.3.5` (strict-rules `^2.1.1`), PHP-CS-Fixer `^3.95.28` y Rector `^2.8`. Las dependencias de ejecución no cambian de restricción (Twig 3.30, Symfony Mailer 8.1 y php-jwt 7.2 ya entraban en los rangos actuales).
- **Sin línea base de mago.** Se revisaron los 107 hallazgos heredados de `mago-baseline.toml` y el archivo se elimina: `mago lint` ya no tolera ninguno. Se corrigieron en el código los `empty()`, `?:`, ternarios anidados, `sprintf` concatenados, asignaciones en condiciones y los `@` que no hacían falta (`shell_exec`, `stat`, `posix_getpwuid`, `inet_pton`, que ahora se valida con `filter_var`). Los que son a propósito llevan `// @mago-expect` con su motivo: los `@` de archivos y carpetas que otro proceso puede crear o borrar a la vez, los del logger (un aviso de PHP no puede romper una respuesta), `var_dump` del helper de depuración. `tagged-todo` se apaga en `mago.toml` porque toma por TODO cualquier "Todo" en español.
- `Router` guarda las rutas en una sola tabla por método (`$routes['get']`, …) en vez de seis propiedades. Si una aplicación extiende `Router` y leía `$getRoutes`, `$postRoutes`, etc., debe usar `self::$routes[...]`.
- `Request` ya no copia `$_REQUEST` en los parámetros: `prepareParams()` los reemplazaba siempre por GET, POST o el cuerpo. Tampoco `TestClient` arma `$_REQUEST`.
- `composer check` sin avisos: dos casts `(int)` sobrantes en `curl_errno()`, las entradas obsoletas del baseline de PHPStan, y la prueba de cookies de sesión ya no vuelca en la consola los `Deprecated` esperados de PHP 8.4.
- Pruebas: `RouterTestController` y `RouterTestMiddleware` en archivos propios.

## [3.13.3] - 2026-11-03

### Corregido
- **Un comando `app:` inexistente salía con código 0.** Mostraba la lista de comandos como si no se hubiera escrito ninguno, así que un script o el CI no detectaban un nombre mal escrito. Ahora informa "no encontrado" y sale con 1.
- **Un comando recién creado no se encontraba mientras la caché de comandos estuviera vieja.** Antes de darlo por inexistente, se vuelve a leer `app/commands/`.

## [3.13.2] - 2026-11-03

### Seguridad
Revisión contra las vulnerabilidades de 2026 de Laravel, Symfony y WordPress; cada una deja una prueba.
- **Una cookie enviada como arreglo (`tknHash[]=x`) respondía 500.** No autenticaba, pero rompía la petición: es el vector de CVE-2026-114509 (TokenGuard de Laravel). `Cookie::has()`/`get()` ignoran ahora las cookies que no son texto, y la petición responde 401.
- **Ejemplo de vhost de Apache: las reglas que protegían `vendor/`, `composer.json`, `app/`, `versaWYS/` y `node_modules/` no coincidían nunca.** A nivel de VirtualHost la ruta empieza con `/` y los patrones no la contemplaban. Con `AllowOverride None` tampoco se lee el `.htaccess`, así que un servidor armado con este ejemplo servía `versaWYS/config/config.json` y `vendor/`. Comprobado en Apache 2.4.
- **Los ejemplos de Apache y nginx ejecutaban cualquier `.php` de la raíz web**, no solo `index.php`: un archivo subido u olvidado en `public/` corría en el servidor (el vector de CVE-2026-119977 en WordPress). Ahora solo `index.php` pasa a PHP-FPM y el resto responde 404.
- **Ejemplo de nginx: un `.js`, `.svg` o `.png` dentro de `app/` o `versaWYS/` se servía directamente**, porque las `location` de estáticos van antes. Las carpetas internas usan ahora `location ^~`, que tiene prioridad.
- El ejemplo de Apache acepta el método `QUERY`.
- Pruebas nuevas: CRLF en correos (CVE-2026-48019), Twig sin `template_from_string` ni sandbox (CVE-2026-46634); en el esqueleto, cabeceras enormes (CVE-2026-108082), cuerpos anidados (CVE-2026-109449), archivos que el sistema escribe en disco y la API sin sesión (CVE-2026-63030).

### Corregido
- **`logs:clear` dejaba los logs de subcarpetas.** Solo borraba los `.log` del primer nivel, así que `logs/orm/` (errores de VersaORM) quedaba intacta. Ahora recorre las subcarpetas y también la carpeta de `database.log_path` si está fuera de `logging.dir`.
- **`cache:clear` dejaba los perfiles del profiler y la caché de comandos.** Ahora vacía `profiler.dir` y borra `versaWYS/cache/commands.php` (se regenera en el siguiente comando). Twig y rate limits se vacían por completo, subcarpetas incluidas; se conservan `.gitkeep` y `.gitignore`.
  - A propósito no se tocan `jwt_revoked` (borrarla haría válidos otra vez los tokens revocados), `db_backups` ni `schedule` (candados de tareas en curso).

## [3.13.1] - 2026-10-29

### Cambiado
- **Requiere VersaORM `^2.2.4`.** En MySQL/MariaDB, el ejecutor de migraciones (una transacción por migración) necesita el arreglo de 2.2.3: el commit implícito de un DDL ya no hace fallar `commit()`/`rollBack()`. En 2.2.4, además, un `commit()` sin transacción sigue siendo un error.

## [3.13.0] - 2026-10-20

### Añadido
- **`TestDatabase` en PostgreSQL:** con `VERSA_TEST_DB=host:puerto:base:usuario:clave`, las pruebas usan ese PostgreSQL desechable en vez de SQLite. Se vacía su esquema `public` y las migraciones corren ahí.
  - Sirve a los proyectos cuyas migraciones modifican columnas o usan SQL propio de PostgreSQL, y prueba contra el motor de producción.
  - `Factory` lee las columnas desde `information_schema`.
- **CI:** la suite del esqueleto corre en SQLite y en PostgreSQL, y las pruebas de caché usan un Redis real.

### Corregido
- **`RedisModel::scan()` se detenía en el primer lote sin coincidencias.** `SCAN` filtra el patrón después de leer cada lote, así que con claves ajenas en la misma base un lote puede venir vacío aunque falten claves. Por eso `Cache::flush()` (`cache:clear`) no borraba nada en un Redis compartido. Ahora `scan()` sigue hasta que el cursor vuelve a 0.

## [3.12.0] - 2026-10-20

### Añadido
- **`route:check` detecta parámetros cruzados:** los parámetros de la URL llegan al controlador en orden, no por nombre. Si `{kbId}` es el primero de la URL pero `$kbId` es el segundo del método, ahora es un error. Así apareció en versaBOT una búsqueda que usaba el ID de la base de conocimiento como ID de empresa.
- **`Loggin::directory()`:** la carpeta de logs (`logging.dir`) en un solo lugar.

### Corregido
- **`logs:list/clear/view/tail`** leían y borraban `versaWYS/logs` del directorio actual en vez de `logging.dir`. El log de `app:schedule:run` también va ahora a `logging.dir`.
- **`controller:delete`, `middleware:delete` y `route:delete`** borraban sin preguntar. Ahora piden confirmación: con `-n` no borran; `--force` omite la pregunta.
- **Códigos de salida:** `seeder:run` y `seeder:runAll` con un seeder inexistente o que falla, y las cancelaciones de los generadores, terminaban con código 0. Ahora terminan con 1, así que `app:deploy:finish` y un CI las ven como fallas.

## [3.11.1] - 2026-10-19

### Corregido
- **Los íconos del menú guardados como fragmento desaparecían:** algunos proyectos guardan solo el `<path …>` y la plantilla pone el `<svg>` alrededor. `sanitizeSvgContent()` (también el filtro Twig `sanitizeSvg`) exigía un `<svg>` completo y devolvía vacío. El menú quedaba sin íconos, y guardar un módulo borraba el suyo. Ahora un fragmento se limpia con la misma lista blanca y se devuelve en su formato.

## [3.11.0] - 2026-10-19

Paso 8 del ROADMAP: programador de tareas, generadores, factories, `Crypt` y URLs firmadas, modo mantenimiento, documentación completa y la suite de pruebas ampliada. Lo que hay que cambiar en el `app/` de cada proyecto está en `UPGRADE.md` («3.10 → 3.11»).

### Añadido
- **Programador de tareas:**
  - Las tareas se definen en `app/schedule.php` con `Schedule::cron(Clase::class)` (una clase de `app/cron`) o `Schedule::command('...')`.
  - Frecuencias: `everyMinute`, `everyMinutes(n)`, `hourly(At)`, `daily(At)`, `weeklyOn`, `monthlyOn` o `cron('expresión')`.
  - `withoutOverlapping()` usa un candado de archivo: si la ejecución anterior sigue corriendo, esa vuelta se omite.
  - Comandos: `app:schedule:run` (una sola línea en el crontab; lanza cada tarea en su propio proceso), `app:schedule:list` (próxima ejecución y resultado de la última) y `app:schedule:exec <id>`.
  - `CronExpression` acepta expresiones cron estándar de 5 campos.
  - **Frecuencia en palabras** («Cada 5 minutos», «Todos los días a las 03:00»): la da `CronExpression::describe()` y la muestra el panel.
  - **La línea sugerida para el crontab** trae la ruta completa de PHP y escribe la salida en `versaWYS/logs/cron.log`. Cron corre con un `PATH` mínimo: con un PHP fuera de `/usr/bin` (cPanel, mise) el comando fallaba sin avisar, y con `/dev/null` el error se perdía.
  - `Schedule::report()` arma lo que muestran `app:schedule:list` y el panel, incluido si el crontab está llamando a `app:schedule:run`. Si no lo está, `app:schedule:list` lo avisa con la línea exacta para el crontab.

- **Instalación a prueba de un hosting sin terminal** (`Installation`):
  - **Primer arranque sin `config.json`:** se crea solo, con clave de sesión propia y token de instalación. Si el servidor no cumple los requisitos, se muestra una página con qué corregir: PHP, extensiones, carpetas con permiso de escritura y HTTPS.
  - **Instalación pendiente** (existe el token y no existe `installed.lock`): toda página lleva a `/install` y la API responde 503 en JSON.
  - **Proyectos ya instalados:** no tienen token, así que no se ven afectados.
  - `ConfigManager::createConfig()` lo comparten `config:init` y el primer arranque.
- **`SystemCheck`**: una sola revisión del servidor para el asistente de instalación y `versaCLI status`. Revisa:
  - la versión de PHP;
  - las extensiones del proyecto y las que piden las dependencias de producción, según `installed.json`, sin herramientas de desarrollo y considerando los polyfills;
  - el driver de la base de datos;
  - las carpetas con permiso de escritura;
  - el frontend compilado;
  - HTTPS, en la web.

  Cada falla dice cómo corregirla en cPanel y en Linux.

- **Generadores modernos:**
  - `versaMODULE` y `RCMD` crean un módulo **aislado por empresa desde el inicio**: migración con `id_empresa`, un modelo que filtra cada consulta por empresa, una FormRequest, un controlador con el modelo inyectado y `Tenant::id()`, rutas REST documentadas y una prueba con `TestClient` que pasa recién generada.
  - Antes, el módulo listaba los registros de todas las empresas, validaba en un middleware comentado y no tenía pruebas.
  - Comandos nuevos: `request:make`, `job:make` y `test:make`. `cron:make` ya no abre otra conexión a la base de datos.
  - Las plantillas viven en `resources/generators`.
- **`Testing\TestDatabase`:**
  - una SQLite desechable con las migraciones y los seeders del proyecto, compartida por toda la suite;
  - `user()`, `empresa()` y `login()` crean datos de prueba con correos y RUT únicos;
  - si otra prueba ya arrancó `TestClient`, usa esa misma base.
- **`TestClient::booted()`.**
- **`Testing\Factory`:**
  - `define(tabla, fn(int $n) => [...])` define los datos por defecto de una tabla;
  - `create` y `createMany` guardan registros, con `created_at` y `updated_at` automáticos;
  - las definiciones se cargan solas desde `versaWYS/tests/factories`;
  - `factory:make` crea una definición, y versaMODULE crea la del módulo.
- **`Crypt`**: cifrado autenticado (AES-256-GCM con openssl) para guardar secretos en la base de datos.
  - `encrypt` acepta textos, números y arreglos; `decrypt` lanza una excepción si el valor fue alterado o se cifró con otra clave.
  - `isEncrypted` sirve para migrar valores guardados en texto plano.
  - La clave sale de `crypt.key` (32 bytes en base64) o, si falta, de `session.key`. Cada uso tiene una clave derivada distinta.
- **`SignedUrl`**: enlaces que vencen, para descargas o confirmaciones por correo.
  - `SignedUrl::make('/ruta', segundos, [params])` firma la ruta, los parámetros y el vencimiento.
  - El middleware `[SignedUrl::class, 'check']` responde 403 si el enlace venció o fue alterado.
- **Modo mantenimiento** (`Maintenance`): `app:down` hace que todo responda 503, con `Retry-After`; la API responde en JSON. `app:up` lo termina.
  - Quien abre `/<clave>` una vez queda con una cookie firmada (no es la clave) y sigue entrando. `--secret` la elige; si no, se genera una.
  - El estado vive en `down.json`, junto a `config.json`: sobrevive a `cache:clear`.
- **El profiler guarda la petición y la respuesta, y las repite en el probador de `/doc`**, como el inspector de ngrok:
  - método, URL con su query, cabeceras y cuerpo de la petición; estado, cabeceras y cuerpo de la respuesta, hasta 64 KB cada cuerpo;
  - sin secretos: `Cookie`, `Authorization`, el token CSRF y todo campo con nombre de secreto quedan como `[oculto]`; de los archivos, solo nombre, tipo y tamaño;
  - «Repetir en el probador» abre `/doc?route=all&replay=<id>`, que pide `/_profiler/<id>.request.json` y precarga el probador. La plantilla `versaRoute.twig` del proyecto debe actualizarse para tener el botón.
- **Entrada con su tipo (type juggling):** `$request->string('campo')` y `$request->integer('campo')`, y `Functions::text($valor)` para un arreglo ya leído. Un arreglo, o un `"1e3"`/`"0x1A"` para `integer()`, devuelve el valor por defecto en vez de convertirse a `"Array"` o a otro número.
- **`NotFound`**: lanzarla desde un controlador o middleware responde 404, como página o JSON según la petición. `RouteParameterMismatch` hereda de ella, y `Tenant::ensure()` la usa: ahora una página recibe la página 404 y no un JSON.
- **`TestClient::postFile(uri, datos, [campo => ruta])`**: un formulario con archivos, para probar subidas (avatares, documentos).
- **`TestClient::withConfig(cambios, fn)`**: corre una prueba con otras claves de `config.json` y después deja la configuración como estaba.
- **Empresa suspendida** (`empresas.estado = 0`): `checkSession` cierra la sesión de sus usuarios, salvo la del superadministrador. Requiere que `Users::findWithCompany()` entregue `empresa_estado` (el esqueleto ya lo hace); sin esa clave, no se revisa.
- **El login explica por qué se cerró la sesión:** `checkSession` vuelve a `/login?motivo=cuenta_desactivada` o `?motivo=empresa_suspendida`.
- **Aviso de mantenimiento para el equipo:** la variable de Twig `maintenance` indica si el sitio está en `app:down`.
- **Caché del esquema de la base en producción** (con `build.debug` en `false`):
  - Qué guarda: lo que el ORM consulta de cada tabla (columnas, índices, claves foráneas). Antes lo consultaba una vez por tabla en cada petición; ahora queda en `Cache`, en archivos o en Redis, y sirve para las peticiones siguientes.
  - Cuánto se gana: en PostgreSQL, ~1,6 ms por tabla y petición con la base en el mismo servidor, más el viaje de red si está en otro.
  - Cuándo se renueva: una migración, o cualquier DDL hecho con el ORM, lo invalida. Un cambio hecho a mano en la base se ve en un día como máximo, o al instante con `cache:clear`.
  - Requisito: VersaORM 2.2 (`VersaORM::schemaCache()`); el kernel pide `versaorm/versaorm-php: ^2.2`.

### Cambiado
- **`app:check:psr4` pasa de 2.612 a ~430 líneas** y queda probado (`CheckPsr4Test`). Sigue revisando lo que funciona en Windows y falla en Linux (estructura PSR-4, mayúsculas de las clases del proyecto en `use`/`new`/`::`/`extends`/`implements`, rutas de `require`/`include`); ya no revisa que los métodos existan, que es trabajo de phpstan y mago. Una importación de namespace (`use app\models as Models;`) ya no se informa como clase inexistente. Los baselines de mago y phpstan bajan (2.809 → 2.443 líneas en phpstan).

### Corregido
- **Con `VERSAWYS_CONFIG` (pruebas, staging), el estado de instalación se leía del proyecto:** si el proyecto tenía `install.token` sin `installed.lock` (recién hecho `config:init`, como en CI), las pruebas veían la aplicación como no instalada. Ahora `installed.lock` e `install.token` se buscan junto al `config.json` en uso, que es donde `createConfig()` ya los escribía.
- **`method_field()` imprimía el método sin escapar** dentro de un atributo HTML; ahora solo admite letras. **`formatRut('')`** accedía a un índice negativo.
- **`GlobalMiddleware::blockedReason($usuario)`**: la regla de cuenta desactivada o empresa suspendida, ahora pública, para las rutas que no pasan por `checkSession` (el heartbeat del panel).
- **Los botones de las páginas de error de producción no funcionaban con la CSP con nonce:** usaban `onclick=`, que esa CSP bloquea. Ahora son enlaces («Recargar», «Volver al inicio»).
- **En debug, un aviso de PHP antes de la respuesta solo decía «Error en la petición»:** ahora muestra el aviso, su archivo y su línea.
- **`Functions::sanitizeSvgContent()` dejaba pasar código ejecutable:** era una lista negra con expresiones regulares (las listas blancas declaradas no se usaban). Pasaban `<SCRIPT src=…>` sin cierre, `java&#9;script:`, `<foreignObject>` y `<style>`; los íconos del menú se imprimen con `|raw`, así que era un XSS almacenado. Ahora analiza el SVG como XML y conserva solo una lista blanca de elementos y atributos: `href` y `url()` solo a `#anclas`, sin DOCTYPE (XXE). Los íconos guardados con entidades (`&lt;svg`) de proyectos 2.x se siguen aceptando.
- **Type juggling en la entrada:**
  - un `_csrf_token` que no era texto (`0`) respondía 500 en vez de 403; ahora solo cuenta un token de texto, y un campo con otro tipo no tapa el de la cabecera;
  - la paginación (`getParamsPaginate`) respondía 500 con `page[]=1` o un filtro como arreglo;
  - las reglas `min` y `max` medían un arreglo como el texto `"Array"`;
  - el límite de intentos de login por cuenta juntaba en un solo contador todos los correos enviados como arreglo.
  - la regla `int` aceptaba `true` y `1.0` como 1, y la regla `array` respondía 500 con un número o un booleano.
- **Repetir en el probador una petición con `_csrf_token` en el cuerpo daba 403:** el `[oculto]` del cuerpo se leía antes que el token de la cabecera. Ahora el replay quita el token y el probador manda el de la sesión.
- **Un cambio de menú o de permisos no llegaba a las sesiones abiertas:** la versión del menú se guardaba en la sesión de quien hizo el cambio, así que los demás usuarios seguían con el menú y los permisos anteriores hasta 5 minutos. Ahora vive en `Cache`, que comparten todas las sesiones.
- **Un parámetro de ruta igual a `0` respondía 405** (`/perfiles/0`): al contar los segmentos de la URL, `array_filter()` descartaba el `"0"`.
- **Con la contraseña vencida, la API seguía respondiendo:** solo las páginas llevaban al perfil, así que el bloqueo se saltaba llamando a la API. Ahora la API responde 403 con `password_expired: true`, salvo el perfil y el cambio de contraseña.
- **Cerrar la sesión por el estado de la cuenta no revocaba el JWT:** el login veía la cookie como una sesión abierta y devolvía al panel, que la volvía a cerrar. Ahora revoca el token igual que el logout.
- **Un GET de API sin permiso (`onlyAdmin`, `onlySuperAdmin`) respondía 302 al dashboard:** un `fetch` sigue la redirección y recibía HTML con 200. Ahora responde 403 en JSON; las páginas siguen redirigiendo.
- **`Cache` en Redis mezclaba proyectos:** las claves eran `cache:<clave>`, sin identificar el proyecto. Dos sitios en el mismo Redis leían la caché del otro, y `Cache::flush()` (también `cache:clear`) borraba la de todos. Ahora cada proyecto tiene su espacio: `cache.prefix`, o uno derivado de `session.key`. Al actualizar, la caché en Redis empieza vacía.
- **Un Redis caído fallaba en silencio:** `RedisModel` atrapa los errores de conexión y devuelve `false` o el valor por defecto, pero solo los registraba con `enableLogging`, que estaba apagado. Ahora quedan en el log `RedisModel`.
- **`Loggin::request()` y `Loggin::performance()` guardaban el nivel en el lugar del mensaje:** el nivel quedaba en INFO y el texto era solo «ERROR» o «WARNING».
- **`CommandExecutor` lanzaba los procesos con `php` sin ruta:** en cron y en PHP-FPM, que corren con un `PATH` mínimo, el proceso hijo no arrancaba y nada lo avisaba. Por eso el programador decía «Lanzada», pero la tarea nunca corría. Ahora usa la ruta completa del PHP actual (`CommandExecutor::phpBinary()`). Además, la salida de cada tarea programada va a `versaWYS/logs/cron.log`.
- **`versaCLI status` pedía `tailwind.config.js`**, que Tailwind 4 ya no usa. Ahora revisa `src/dashboard/css/dashboard.css`. Sus extensiones y requisitos salen de `SystemCheck`.
- **Una instalación nueva sin `config.json` mostraba un error fatal de PHP con código 200 en cualquier página.** Con la configuración creada pero sin instalar, llevaba al login y `/install` solo era accesible con el token que imprime la terminal.
- **La barra del profiler no cambiaba al navegar en el SPA.** Ahora cada respuesta lleva `X-Versa-Profiler` y la barra pide `/_profiler/<id>.json`. CARGA mide cada página, y las demás llamadas a la API se cuentan.
- **Una sola barra de debug:** la franja roja que dibujaba `versaTwig` ahora es la del profiler. Si el profiler está apagado, `versaTwig` vuelve a dibujar la suya.

## [3.10.0] - 2026-10-15

Paso 8 del ROADMAP, ítem 1: panel de depuración y profiler.

### Añadido
- **Profiler** (solo con `build.debug`):
  - Cada página HTML muestra una barra con estado, tiempo, número y tiempo de las consultas, memoria y controlador, con aviso de N+1 y de excepciones.
  - `/_profiler` lista las últimas 100 peticiones y `/_profiler/<id>` muestra el detalle: tiempo de cada middleware y del controlador, cada consulta SQL con su duración y su error, posibles N+1 (la misma consulta 5 veces o más), excepciones, caché, claves de sesión y trabajos encolados.
  - **Acceso:** solo desde la propia máquina o desde `profiler.allowed_ips`; a cualquier otro le responde 404.
  - **Privacidad:** nunca guarda valores de consultas, de la URL ni de la sesión, ni datos de trabajos, cookies o cabeceras.
- **`versaCLI <comando>` sin `php`:**
  - El paquete trae el lanzador `bin/versaCLI`. Se instala una vez por máquina copiándolo a `~/.local/bin`, y busca el proyecto desde la carpeta actual hacia arriba.
  - El `versaCLI` del proyecto (`stubs/versaCLI`) es ejecutable, así que también funciona `./versaCLI <comando>`.

### Cambiado
- Requiere `versaorm/versaorm-php` `^2.1`, que entrega cada consulta al profiler (`VersaORM::onQuery`).



Cierre del ROADMAP: revisión final de los criterios de salida de los siete pasos, con los límites conocidos.

### Corregido
- `php versaCLI cache:clear` también vacía la caché de la aplicación (`Cache`). Antes solo limpiaba Twig y rate limiting.

### Documentación
- **ROADMAP.md:**
  - el estado al día de los pasos 3 y 4;
  - la revisión final de los criterios de salida, con evidencia por criterio;
  - los límites conocidos.
- **LIFECYCLE.md:** cómo se crean los controladores, las Form Requests, `Output` y dónde extender (validación, permisos, servicios, cola).
- **DECISIONS.md:**
  - el contenedor, `Response` sin `exit()` y los mensajes de validación, revisados por el paso 7;
  - dos decisiones nuevas: colas, caché y archivos, y el sitio de documentación.
- **UPGRADE.md:** de 3.2 a 3.9, con lo que conviene revisar.
- **SECURITY.md** y **THREAT_MODEL.md:** `Gate`, `Tenant`, `FormRequest`, `Storage`, la cola, la caché y la página de debug, con su prueba.



Fase E del paso 7 (ROADMAP.md): la página de error del modo debug.

### Cambiado
- **Error en modo debug, desde el navegador**: antes respondía un JSON crudo. Ahora muestra una página con:
  - el mensaje;
  - el código alrededor de la línea que falló y de cada archivo de la aplicación en la traza (los de `vendor/` atenuados);
  - el error SQL de VersaORM;
  - la petición, con su id.
- La página no usa Twig, por si es Twig lo que falló. Escapa todo y su `<style>` lleva el nonce de la CSP.
- Las API y el SPA siguen recibiendo JSON, ahora con `code`: el fragmento de la línea del error.
- En producción nada cambia.



Fase D del paso 7 (ROADMAP.md): caché, colas y archivos, sin dependencias nuevas.

### Añadido
- **`Cache`**: `get`, `set` (con segundos de vida), `has`, `remember`, `forget`, `flush`.
  - Por defecto en archivos (`cache.dir`); con `cache.driver: "redis"` usa RedisModel.
  - Guarda valores JSON, igual en los dos almacenes.
- **`Queue`** y la interfaz **`Job`**: trabajos en la tabla `versa_jobs`.
  - `Queue::push(Trabajo::class, $datos, delay:, tries:, queue:)`.
  - Un fallo se reintenta con espera creciente. Agotados los intentos, el trabajo queda fallido.
  - Un trabajo de un worker caído se retoma a los 10 minutos.
  - `queue.driver: "sync"` ejecuta en el acto.
  - `Queue::createTable()` define la tabla para la migración del proyecto.
- Comandos `app:queue:work` (con `--stop-when-empty` para cron), `app:queue:failed` y `app:queue:retry <id|all>`.
- **`Storage`**: archivos bajo `storage.root` (`versaWYS/storage`).
  - `put` (atómico), `get`, `exists`, `delete`, `files`, `path`.
  - Rechaza `..`, rutas absolutas y bytes nulos.
- Claves nuevas en la configuración: `cache`, `queue`, `storage` (`config:align` las agrega).



Fase C del paso 7 (ROADMAP.md): validación y autorización.

### Añadido
- **`Validator::make($datos, $reglas, $mensajes)`**: reglas como texto (`'required|max:120'`) o arreglo, con closures como reglas propias.
  - Datos anidados (`cliente.email`) y cada elemento de un arreglo (`items.*.cantidad`). El error lleva la ruta completa (`items.1.cantidad`).
  - Mensajes por `campo.regla`, por `items.*.campo.regla` o por campo.
  - `validated()` devuelve solo los campos con reglas, sin modificarlos. `Functions::validateParams()` sigue igual y usa `Validator`.
- **`FormRequest`**: un controlador que la recibe como parámetro ya tiene los datos validados; si no, responde 422 con `errors`, o 403 si `authorize()` devuelve false.
- **`Gate`**: permisos con closures o clases de política (`define('factura.anular', [PoliticaFacturas::class, 'anular'])`), `before()` para un superadministrador, `allows`/`denies`/`authorize` (403).
- **`Tenant`**: `id()` de la empresa seleccionada, `owns($fila)` y `ensure($fila)`, que responde 404 si la fila no existe o es de otra empresa.

### Corregido
- **`int:1,2,3` rechazaba cualquier valor**: comparaba el número con la lista como texto.



Fase B del paso 7 (ROADMAP.md): contenedor de dependencias optativo.

### Añadido
- **`Container`**: los controladores y middlewares se crean con él.
  - **Constructor:** los parámetros tipados con una clase se resuelven solos, recursivamente; detecta dependencias circulares y explica qué falta registrar.
  - **Métodos:** lo tipado con una clase viene del contenedor y el resto recibe los parámetros de la ruta en orden. Un `int $id` recibe el número, y si no lo es la ruta responde 404 (`RouteParameterMismatch`).
  - Un controlador sin tipos funciona igual que antes.
- Registros base: `Request` y `Session` (los de la petición), `versaTwig`/`Twig\Environment`, `Cookie`, `VersaORM`. La aplicación agrega los suyos en `app/container.php` (opcional).
- `TestClient::container()`: en pruebas, `->instance(Servicio::class, $doble)` reemplaza un servicio (p. ej. el de correo) y `forget()` lo devuelve.

### Corregido
- **`ContentType` en su propio archivo.** Estaba dentro de `MailSender.php` y solo existía si antes se había cargado `MailSender`: usarlo directamente fallaba con «Class not found». `AutoloadTest` comprueba ahora que cada archivo de `src/` declare un solo tipo, con su nombre.

## [3.5.0] - 2026-10-15

Primera fase del plan para estar al nivel de Laravel y Symfony en lo que hace seguro y productivo el trabajo diario (ver ROADMAP.md, paso 7): probar una aplicación sin levantar un servidor.

### Añadido
- **`Testing\TestClient`**: la petición recorre el kernel completo en el mismo proceso: cabeceras de seguridad, rutas, middlewares, controlador, sesión, CSRF, base de datos y plantillas.
  - Se comporta como un navegador: guarda las cookies y manda el token CSRF de la sesión (en la cabecera y en el campo `_csrf_token` de los formularios). `withoutCsrfToken()` permite probar que una ruta lo exige.
  - `login()` entra por el formulario real del panel.
  - **`Testing\TestResponse`** trae `assertStatus`, `assertOk`, `assertRedirect`, `assertSee`, `assertJson`, `assertJsonPath`, `assertHeader`.
  - En el esqueleto, 9 pruebas de la aplicación corren en 2 s.
- **`Output`**: único punto por el que el kernel escribe la respuesta (cabeceras, estado, cookies, `exit()`). En producción hace lo mismo que antes; en pruebas registra la respuesta y termina la petición con `RequestHalted` en vez de `exit()`.
- **`Request::id()`**: el identificador de la petición (`X-Request-Id`); `Loggin::requestId()` lo usa.

### Corregido
- `Request::getHeader()` fallaba con `php -S` y en consola, donde no existe `getallheaders()`: ahora lee `$_SERVER`.
- `Session` solo cambia la configuración de PHP que difiere, y regenera el id a mano si PHP no lo permite por salida previa (solo ocurre en pruebas por consola).

## [3.4.0] - 2026-10-15

### Añadido
- **`php versaCLI config:align`** lleva un `config.json` a la estructura actual del kernel sin cambiar cómo se comporta la aplicación:
  - agrega las claves que faltan con su valor por defecto, que es el que ya se estaba usando;
  - quita las que el kernel ya no lee (`build.cacheRoute*`, `security.sanitize_input`, `logging.use_redis`, `twig.auto_escape`…);
  - conserva los valores y las claves propias del proyecto, en el orden de `config.default.php`;
  - deja una copia del original (`config.json.<fecha>.bak`, permisos 600). `--dry-run` solo informa.
  - Como `config.json` no está en git, se corre en cada servidor después de desplegar.

### Cambiado
- `config:init` ya no escribe las claves obsoletas: un proyecto nuevo nace alineado.

## [3.3.3] - 2026-10-14

### Cambiado
- **`validateParams`: un campo obligatorio que falta o llega vacío dice "El campo X es obligatorio"**, en lugar de "no existe" (si no llegaba) o "es requerido" (si llegaba vacío). Si una aplicación compara el texto del mensaje, tiene que actualizarlo.

## [3.3.2] - 2026-10-14

Lo que encontró construir una aplicación nueva desde cero (`composer create-project versawys/versawys`): un tablero kanban con tareas, etiquetas y notas, generado con `versaMODULE`.

### Corregido
- **`onlyUserWithAccess` negaba la pantalla a todo usuario que no fuera admin**, aunque su perfil la tuviera en el menú: comparaba la URL completa (`/admin/tableros?x=1`) con la del menú, que se guarda relativa al panel (`/tableros`). Ahora compara la ruta relativa al panel, sin query string, con `admin` o con `admin.custom_url`. Ningún proyecto la usaba; solo el código que genera `route:make`.
- **`route:make` con un nombre en CamelCase** importaba el middleware en minúsculas (`NotasrapidasMiddleware`).
- **`versaMODULE:twig`** generaba un controlador que renderizaba `dashboard/{nombre}/index`, una plantilla que no existe; ahora usa la que crea `front:makeTwig`.
- **`--force` ahora responde que sí** a la confirmación de sobrescribir un archivo generado, como dice la ayuda.

### Cambiado
- **`versaMODULE` y `RCMD` crean también la migración**, con el mismo nombre de tabla que el modelo (`NotasRapidas` → `notas_rapidas`).
- **Lo generado funciona sin tocarlo y sigue el estilo del esqueleto:**
  - la migración crea la tabla con `id()` y `timestamps()`, y la borra en `down()`;
  - el modelo trae `all()`, y el controlador, la API `list()`;
  - la ruta queda documentada, con la pantalla en `onlyUserWithAccess` y la API en un grupo con `checkSession`;
  - el middleware trae un ejemplo con `validateParams`;
  - el componente Vue está en TypeScript, con migas de pan, y ya consulta la API.

### Desarrollo
- Pruebas nuevas: `GeneratorsTest` (lo generado es PHP válido y los nombres, la tabla y la vista calzan entre sí) y `PanelPathTest`.
- Línea base de mago: quitadas 33 entradas de hallazgos que ya no existen.

## [3.3.1] - 2026-10-14

Sin cambios de comportamiento: herramientas y formato.

### Desarrollo
- **Las mismas herramientas de calidad que los proyectos** (vservDigitalizacion, versaSTORE, anima): php-cs-fixer y rector con su misma configuración, Pint y mago. `composer fixer:all` las corre en el mismo orden que en vserv; `mago fmt` es el último paso y la CI verifica `mago fmt --dry-run` en lugar de Pint. Todo el código quedó formateado así.
- Rector no convierte métodos estáticos en métodos de instancia: en una biblioteca cambiaría cómo los usan las aplicaciones.
- Nueva prueba: cada `#[SensitiveParameter]` resuelve al atributo de PHP. Al importar nombres, rector lo dejó como `#[SensitiveParameter]` con su `use`; sin el `use`, PHP lo ignoraría y las contraseñas aparecerían en las trazas de error.
- Comprobado contra el esqueleto y los cuatro proyectos: mismas pruebas y `app:check:deploy` en verde.
- **mago** (`carthage-software/mago` 1.57) en las herramientas del kernel: `mago lint` corre en `composer check` y en la CI, con `mago.toml` y una línea base de los 159 hallazgos heredados (`mago-baseline.toml`). Un hallazgo nuevo hace fallar la CI. Revisados los de seguridad: comparaciones de tokens del analizador de PHP, `xdebug_info()` de `/up` y `$_REQUEST` en `Request` son falsos positivos y quedan en la línea base. `mago analyze` queda como `composer mago:analyze` (ver DECISIONS.md).

## [3.3.0] - 2026-10-14

Cambios a partir del primer escaneo con versaSecurity sobre el esqueleto. De sus 12 hallazgos, 4 eran falsos positivos verificados (54 "directory traversal" que eran URLs de assets en la página 404, y el "bypass" de `/admin`, que responde 302 al login); 5 eran propios de correr en local sin HTTPS (HSTS y cookies `Secure` se activan en producción). Los cambios:

### Añadido
- **`Permissions-Policy`**, configurable con `permissions_policy`. Por defecto: cámara, micrófono y ubicación solo para el propio sitio; pagos, USB, puerto serie y Bluetooth para nadie. Vacío para no enviarla.
- **`X-XSS-Protection: 0`**: apaga el filtro XSS antiguo de los navegadores, como recomienda OWASP.

### Cambiado
- **Con `csp.nonce`, `script-src` ya no incluye `'unsafe-inline'`.** Los navegadores con soporte de nonce ya lo ignoraban; ahora un script inline sin nonce no corre en ninguno. Verificado en Chrome con el panel del esqueleto: 0 bloqueos.
- **`Cookie::set()` sin `$secure` usa `session.user_cookie.secure`** (true por defecto) en vez de `false`. La cookie `expiratePass` que crean los `UsersController` de los proyectos ahora tiene `Secure` en producción.

## [3.2.1] - 2026-10-14

Ampliación de las pruebas de seguridad: de 65 a 98. Lo que encontraron:

### Seguridad
- **Detalles internos en respuestas de error.** En los proyectos hay 44 respuestas con `'errors' => $e->getMessage()` y 370 con el mensaje de una excepción en `message`; el de VersaORM trae la consulta SQL completa. En producción, un `message`, `error` o `errors` de una respuesta fallida con rastros internos (SQLSTATE, `SQL failed`, PDO, trazas, rutas del servidor) se reemplaza por "Error interno del servidor (ref. <request_id>)", y el original queda en el log `security` con la misma referencia. Los errores de validación no cambian.
- **Sesión solo por cookie:** `session.use_only_cookies` y `session.use_trans_sid` se fijan en el kernel; antes dependían del php.ini y, mal configurados, ponían el id de sesión en la URL.
- **CSRF:** una sesión sin token o un token enviado como arreglo (`_csrf_token[]=…`) terminaban en un `TypeError` y una respuesta 500; ahora son simplemente inválidos (403).

### Corregido
- `twig.auto_escape` nunca tuvo efecto: Twig llama a la opción `autoescape`. El escape HTML queda siempre activo y la clave pasa a las deprecadas (`app:check:deploy` la lista).
- `Response` no emite un aviso si falta `REQUEST_METHOD` (comandos de CLI).

### Pruebas nuevas
JWT (emisión, payload alterado, otra clave, `alg: none`, vencido, revocación, `jti` con `../`), CSRF con entradas malformadas, cookie de sesión con un php.ini inseguro, escape de Twig y `csp_nonce()`, límite de intentos por cuenta desde varias IP, rutas con `..` codificado, byte nulo y barras invertidas, y excepciones no controladas en producción (API y navegador).

## [3.2.0] - 2026-10-14

Avance del ROADMAP: pasos 1 y 2 completos, decisiones de los pasos 3 a 5 documentadas.

### Seguridad
- **Subida de archivos:** `moveToNewName()` rechaza destinos con `..`. Si una aplicación armaba la ruta con un nombre enviado por el cliente, un `../` sacaba el archivo de la carpeta prevista.
- **URL base sin `build.base_url`:** la cabecera `Host` solo se usa si es un nombre de host o una IP con puerto. Antes, cualquier valor terminaba dentro de los enlaces de los correos (por ejemplo `evil.test"><img…`).
- **URL propia del panel:** solo se reescribe el prefijo. Antes `/panel/a/panel` se convertía en `/admin/a/admin`.
- **Logs:** los valores de claves con nombre de secreto (`password`, `token`, `secret`, `api_key`, `authorization`, `cookie`, `csrf`) se reemplazan por `[oculto]` en el contexto, a cualquier profundidad. La IP de las entradas de error es la del cliente (respeta `trusted_proxies`), no la del proxy.

### Añadido
- **`request_id`** en cada entrada de log y en la cabecera `X-Request-Id`. Se respeta el que envía un proxy de `trusted_proxies`.
- **Migraciones en transacción:** cada `migrate:up` corre su migración y su registro en una transacción. En PostgreSQL, una migración que falla a la mitad ya no deja tablas creadas sin registrar (verificado: con 3.1.2 la tabla quedaba huérfana).
- **`--no-interaction` (`-n`)** en versaCLI: toda pregunta toma su valor por defecto sin leer la entrada, y una confirmación es "no".
- **Validación:** reglas `nullable` (el campo puede faltar o venir vacío), `in:a,b,c` y `boolean`.
- **`app:check:deploy` valida la configuración** contra `config.default.php`: tipos (un `"false"` en texto donde va `false` es crítico con `--production`), claves desconocidas en las secciones donde un error de tipeo desactiva una protección (`session`, `build`, `auth`, `cors`…) y claves sin efecto.
- **Rutas duplicadas:** `route:check` y `app:check:deploy` marcan como error dos declaraciones con el mismo método y URL, porque la que se carga después reemplaza a la otra sin aviso.
- `composer bench` y `BENCHMARK.md`: línea base de rendimiento repetible, con el entorno de cada medición.
- Documentos: `API.md` (qué es estable, interno o deprecado), `LIFECYCLE.md` (recorrido de una petición), `DECISIONS.md` (lo evaluado y no implementado, con su señal de revisión).
- Pruebas del kernel: de 15 a 65. Cubren Router (HEAD, 405, grupos, barras, override, panel oculto, 404 sin detalles), archivos, rate limiting (incluida concurrencia con 8 procesos), validación, configuración, contrato kernel ↔ app, logs y escape de comandos.

### Corregido
- **`required` rechazaba `0`, `"0"` y `false`** (usaba `empty()`): un estado o una cantidad en 0 no se podían enviar. Ahora solo cuentan como vacíos `null`, un texto vacío o con solo espacios y un arreglo vacío.

### Cambiado
- **`min` y `max` cuentan caracteres, no bytes.** "José" mide 4. Un texto con tildes que antes pasaba `min` contando bytes puede dejar de pasarlo.
- Un `migrate:refresh`/`dropAll` cancelado termina con código 1: un script no debe leer "éxito" si no se hizo.
- Dentro de versaCLI, los errores se muestran en la terminal según `Response::$cli` (lo activa versaCLI) y no según `PHP_SAPI`, para que las pruebas reciban la respuesta HTTP.
- `config:init` ya no genera `session.user_cookie.key_encript`.

### Deprecado (se elimina en 4.0)
- `SecurityUtils::validateCsrfToken()`: usar `Functions::validateCSRFToken()`.
- Claves de configuración sin efecto: `session.user_cookie.key_encript`, `twig.default_template_404`, `api.auth`, `rate_limiting.storage` y los restos de `build.cacheRoute*`. `app:check:deploy` las lista.

## [3.1.2] - 2026-10-14

### Seguridad
- **`trusted_proxies`:** un prefijo no numérico (`10.0.0.1/abc`) se leía como `/0` y el kernel confiaba en **todas** las direcciones de esa familia: cualquiera podía falsificar su IP con `X-Forwarded-For` y esquivar el rate limiting. Ahora las entradas inválidas se ignoran, se registran con `error_log` indicando cuál es, y `app:check:deploy` las marca (crítico con `--production`). `Request::parseProxyRange()` es la validación común.
- **`/up`** entregaba versiones de PHP y del kernel, OPcache y Xdebug a cualquier petición que llegara desde `127.0.0.1`, lo que incluye todas las visitas cuando hay un proxy en el mismo servidor. Ahora el detalle solo se entrega con la cabecera `X-Versawys-Health`, firmada con `session.key`, que envía `app:check:deploy`.
- Si no se puede escribir en `versaWYS/cache/jwt_revoked/`, el logout no revocaba el JWT y no quedaba rastro. Ahora se registra en el log `security`, y `app:check:deploy` revisa los permisos de esa carpeta.

### Añadido
- Suite de pruebas PHPUnit del kernel (`composer test`), incluida en `composer check`. Cubre proxies confiables, `/up` y el Router: el `code` de la respuesta como estado HTTP, middlewares que cortan la petición y parámetros de ruta.
- `THREAT_MODEL.md`: activos, límites de confianza, amenazas con su mitigación y su prueba, y lo que queda fuera del alcance del kernel.
- `SECURITY.md`: comportamiento ante fallos (qué pasa cuando una protección no puede funcionar) y superficie sin sesión.

### Corregido
- `Request` usa GET como método por defecto cuando `REQUEST_METHOD` no está definido.

## [3.1.1] - 2026-10-14

### Cambiado
- `route:make` (y `RCMD`, `versaMODULE`) incluye un ejemplo comentado de ruta `QUERY` para búsquedas con filtros en el cuerpo, con la forma de enviarla en desarrollo (`X-HTTP-Method-Override`).

## [3.1.0] - 2026-10-14

### Añadido
- **`csp.unsafe_eval`.** Con `false`, `script-src` deja de incluir `'unsafe-eval'`: un script inyectado ya no puede ejecutar código con `eval` ni `new Function`. Vue solo lo necesita si compila plantillas en el navegador (un `template:` en texto); los `.vue` compilados y las funciones `render` no. Por defecto `true`, así los proyectos existentes no cambian; `config:init` crea los nuevos con `false`, porque el panel base ya no compila en el navegador.

### Verificación
El panel base se recorrió con Chrome sin interfaz (login, 10 pantallas, navegación SPA, 404, selector de empresa) con nonce y sin `'unsafe-eval'`: 0 bloqueos. Con el `vue-loader` anterior, que usaba `template:`, se bloquean todas las pantallas.

## [3.0.0] - 2026-10-14

Versión mayor: quita lo que en 2.x quedó solo por compatibilidad. **−643 líneas** en `src/` y el baseline de phpstan baja de 2.959 a 2.815. Cómo actualizar: [UPGRADE.md](UPGRADE.md#de-2x-a-30).

### Eliminado
- **`security.sanitize_input`.** `getAllParams()` entrega la entrada tal como llega. El sanitizador escapaba el HTML dos veces y borraba frases que parecían SQL (`select from ...`), lo que alteraba los datos guardados sin proteger de verdad: el escape corresponde al mostrar (Twig y Vue) y el SQL va con parámetros. `app:check:deploy` avisa si la clave sigue en `config.json`.
- `route:compile`, `route:cache`, `route:clear-cache` y `cache:routes`, que no hacían nada desde 2.10.
- 22 métodos públicos sin uso en el kernel ni en los proyectos (y 9 privados que solo ellos llamaban): la cadena del sanitizador en `SecurityUtils`, los envoltorios de rate limit de `GlobalMiddleware` y otros. La lista y sus reemplazos están en UPGRADE.md.

### Sin cambios
- El contrato kernel ↔ app y la ubicación de `config.json` (incluida la ruta antigua `versaWYS/kernel/config/`).

## [2.11.1] - 2026-10-14

### Corregido
- La CSP agrega a `connect-src` el origen de `websocket_service.ws_url` (esquema, host y puerto). Cuando el websocket corría en otro puerto o dominio, el navegador bloqueaba la conexión y había que repetir esa URL en `csp.connect-src` de cada servidor. Lo encontró la prueba del inbox de versaBOT.

## [2.11.0] - 2026-10-14

### Añadido
- **Nonce de CSP** (`csp.nonce`). Cada petición genera un nonce que se agrega a `script-src`, y los `<script>` inline solo corren si lo llevan. Un script inyectado por XSS deja de ejecutarse. En las plantillas se usa `<script nonce="{{ csp_nonce() }}">`; para los scripts que crea el JavaScript, `<meta name="csp-nonce" content="{{ csp_nonce() }}">`. Apagado por defecto: los proyectos existentes no cambian. `config:init` crea los nuevos con el nonce activo, porque el panel base ya está preparado.
- `SecurityUtils::cspNonce()` y la función Twig `csp_nonce()`, que devuelve vacío si la opción está apagada; así las plantillas pueden llevarla siempre.

### Cambiado
- El HTML de error que genera el kernel usa `data-history-back` en vez de `onclick="history.go(-1)"`: con nonce, los manejadores inline quedan bloqueados.

### Verificación
El panel base se recorrió con Chrome sin interfaz por el protocolo de DevTools: login, 10 pantallas, el 404, la navegación SPA, el botón "Volver" y el selector de empresa.
- Con el nonce activo y sin adaptar las plantillas: 13 bloqueos.
- Ya adaptadas: 0 bloqueos y 0 errores de JavaScript, con el nonce activo y con el nonce apagado.

## [2.10.0] - 2026-10-14

Limpieza a partir de la auditoría de sobreingeniería: **−2.060 líneas**. El baseline de phpstan baja de 3.103 a 2.959 líneas.

### Eliminado
- **Caché de rutas.** Medido con OPcache: cargar `app/routes` tarda 308 µs y la caché concatenada 463 µs, así que no aceleraba nada y además podía servir rutas desactualizadas. Las rutas se leen siempre de `app/routes` y se ignora `build.cacheRoute`. `route:compile`, `route:cache`, `route:clear-cache` y `cache:routes` se mantienen para no romper hooks antiguos: solo avisan y borran los archivos compilados que hayan quedado. `app:deploy:finish` ya no los ejecuta.
- **`app:check:psr4 --deadcode`**, un analizador estático hecho a mano de ~760 líneas. Para métodos y variables sin uso: phpstan o mago. El chequeo PSR-4 y de mayúsculas no cambia.
- **Logs en Redis** (`logging.use_redis`) y `Loggin::stats()`: no los usaba ningún proyecto. Los logs siguen en archivo.
- **Búsqueda de `cacert.pem`** en rutas de XAMPP, WAMP y Git para Windows dentro de `Functions::httpRequest`. curl usa `curl.cainfo` y `openssl.cafile` del php.ini o los certificados del sistema (en Windows, `CURLSSLOPT_NATIVE_CA`). Probado: HTTPS con verificación funciona sin nada configurado.

### Cambiado
- Las cuatro copias de la detección de "petición API" (Session, File, versaTwig, Request) pasan a una sola, `Request::isApiRequest()`. Una navegación SPA (`X-Spa`) no cuenta como API en ningún caso, igual que en el router.
- `app:check:deploy` revisa permisos de escritura en la carpeta real de configuración (antes, `versaWYS/kernel/config` fijo).

## [2.9.0] - 2026-10-14

### Corregido
- **Validación de parámetros:**
  - `int` sin parámetro rechazaba números válidos (`"5"` daba "no es válido").
  - `integer` y `string` no existían y dejaban pasar **cualquier** valor. Ahora `integer` es un alias de `int`, `int` rechaza decimales y `string` acepta texto o números pero no arreglos ni booleanos.
  - Una regla desconocida es un error de validación: ya no deja pasar el dato en silencio.
- `app:check:psr4`, `status` y la lectura de `composer.lock` le preguntan a Composer qué `composer.json` instaló el vendor en uso. Funciona con `composer.json` en la raíz del proyecto (`composer create-project`) o en `versaWYS/`, aunque el proyecto tenga otro `composer.json` solo para scripts.
- `app:check:deploy --url` también prueba `/composer.lock`.

## [2.8.0] - 2026-10-14

### Añadido
- **`php versaCLI app:deploy:finish`**: el único hook `post_deploy` que necesita un proyecto. Aplica `versaWYS/config.compartida.json` si existe, y luego corre `migrate:up`, `cache:twig`, `route:compile`, activa la caché de plantillas, `command:refresh` y `app:check:deploy --production`. Se detiene en el primer paso que falle. Cuando el kernel agregue un paso, los `versa_deploy.yml` no cambian.
- **`php versaCLI app:kernel:publish [--force]`**: el kernel trae `index.php`, `versaCLI`, los `.htaccess` y los ejemplos de Apache y nginx. Crea los que faltan en el proyecto y muestra el diff de los que difieren; `--force` los reemplaza. `app:check:deploy` avisa si falta alguno o si difiere.

## [2.7.0] - 2026-10-14

### Añadido
- Método HTTP **`QUERY`** (IETF): `Router::query($ruta, $callback)`, una consulta segura e idempotente con cuerpo (filtros y búsquedas que no caben en la URL o no deben quedar en los logs). No exige CSRF, igual que GET. Responde con `Accept-Query`, aparece en `Allow` (405), en CORS y en `/doc`.
- `X-HTTP-Method-Override` en peticiones POST, además del campo `_method`. `php -S` (`versaCLI serve`) responde **501** a `QUERY`, así que en desarrollo, o detrás de proxies que no lo dejan pasar, se envía como POST con esa cabecera.

### Corregido
- PUT, PATCH, DELETE y QUERY ignoraban el cuerpo JSON si el `Content-Type` traía `; charset=utf-8`.

### Interno
- Las 5 copias de `get`/`post`/`put`/`patch`/`delete` pasan a un `add()` común, y las rutas se guardan sin acceso dinámico a propiedades. El baseline de phpstan baja de 3.367 a 3.103 líneas.

## [2.6.0] - 2026-10-14

### Añadido
- Ruta **`/up`** en el kernel, sin sesión, para el despliegue y los monitores. A cualquiera le responde `{"status":"ok"}`. A las peticiones del propio servidor les agrega la versión del kernel y de PHP, y el estado de OPcache y Xdebug **tal como corren en el servidor web**, que puede diferir del PHP de la terminal.
- `app:check:deploy --url` (o `--production` con `build.base_url`) consulta `/up`. Con `--production`, OPcache desactivado o Xdebug activo en el servidor web son críticos.

### Medición
Con `vendor/bin/pest --group=bench` en el esqueleto (php -S con OPcache, sin Xdebug), el p50 fue: página Twig 1,4 ms, API con sesión 1,9 ms y 404 1,1 ms. Con Xdebug activo y la caché de Twig apagada, la misma página tarda 15 ms: la configuración del servidor pesa más que cualquier optimización del kernel.

## [2.5.0] - 2026-10-14

### Añadido
- `security.sanitize_input`. Con `true` (también si falta la clave, como hasta ahora), `getAllParams()` reescribe la entrada: escapa el HTML **dos veces** (`O'Brien` se guarda como `O&amp;#39;Brien`) y borra frases que parecen SQL (`select from tabla` → `tabla`). Con `false` entrega lo que envió el cliente; el escape se hace al mostrar, porque Twig y Vue escapan por defecto.
- `config:init` crea los proyectos nuevos con `false`. `app:check:deploy` recuerda la opción cuando sigue activa.

### Para pasar un proyecto existente a `false`
Revisar que ningún `|raw` (Twig) ni `v-html` (Vue) muestre datos que escribe un usuario sin sanitizarlos. Los datos ya guardados con entidades se quedan como están.

## [2.4.1] - 2026-10-14

### Corregido
- `app:check:deploy --url`: un 200 con cuerpo vacío ya no cuenta como archivo expuesto. Los kernels anteriores a 2.1 responden así a los archivos inexistentes, y un PHP ejecutado sin salida, como `vendor/autoload.php`, tampoco expone nada.

## [2.4.0] - 2026-10-14

### Añadido
- `app:check:deploy --url=https://...`: pide al sitio real `.env`, `.git/config`, `config.json`, `composer.*`, `vendor/`, `logs/`, `versaCLI`, `node_modules/` y un archivo de `app/routes`. Si alguno responde 200, es un crítico. Con `--production` usa `build.base_url` si no se indica la URL, así que corre sola como último hook del despliegue.
- Dependabot para las dependencias y las GitHub Actions del kernel.

## [2.3.0] - 2026-10-14

### Seguridad
- `Request::getBaseUrl()` ya no acepta `X-Forwarded-Host` / `-Proto` de cualquier cliente. Antes bastaba enviarlas para que el enlace del correo de recuperación de contraseña apuntara a otro dominio. Ahora solo valen si la petición viene de `trusted_proxies`.
- `Request::getIp()` lee `X-Forwarded-For` solo desde `trusted_proxies` (IPs o rangos CIDR, IPv4 e IPv6). Así, detrás de un proxy el rate limit cuenta la IP del cliente y no la del proxy.
- Un fallo interno en una página HTML responde **500** en vez de 404, sin detalles en producción.
- Cabecera `Cross-Origin-Opener-Policy: same-origin-allow-popups`.
- `Functions::hash()` usa `PASSWORD_DEFAULT` (bcrypt con costo 12 desde PHP 8.4) y `Functions::needsRehash()` permite renovar hashes antiguos al iniciar sesión. Argon2id se descartó: no viene en todas las compilaciones de PHP.

### Añadido
- `build.base_url`: URL pública fija para los enlaces generados. `app:check:deploy` avisa si está vacía.
- `trusted_proxies` en la configuración.

### Cambios a revisar al actualizar
- Si el sitio está detrás de un proxy o balanceador que termina TLS, configurar `trusted_proxies` o `build.base_url`. Si no, los enlaces generados saldrán con `http://`.

## [2.2.0] - 2026-10-14

### Añadido
- `php versaCLI config:merge <archivo.json>`: aplica ajustes versionados en el proyecto, sin secretos (CSP, CORS, correo...), sobre el `config.json` de la máquina. Pensado como hook de despliegue: es idempotente y reemplaza las listas enteras.

## [2.1.1] - 2026-10-13

### Corregido
- Se instala en PHP 8.3, como declara: `symfony/mailer` acepta `^7.3 || ^8.1` (8.x exige PHP 8.4).

### Eliminado
- Dependencia `twig/extra-bundle`: no se usaba y arrastraba el FrameworkBundle de Symfony. Las dependencias en ejecución bajan de 41 a 21 paquetes. El filtro `inline_css` sigue disponible (`twig/cssinliner-extra`).

## [2.1.0] - 2026-10-13

Primera versión publicada como paquete de Composer. Hasta 2.0.0 el kernel vivía copiado en `versaWYS/kernel` de cada proyecto.

### Añadido
- `versaWYS\kernel\App::run()` y `CommandLineInterface::main()`: `index.php` y `versaCLI` quedan en dos líneas.
- `ConfigManager::dir()` y `ConfigManager::defaults()`.
- `app:check:deploy` revisa el contrato kernel ↔ app (métodos de `app/` que el kernel necesita).
- La versión del framework se lee de Composer (`versaCLI version`, `config.framework`).
- Compatibilidad con VersaORM `^1.9 || ^2.0`.

### Cambiado
- La configuración de proyectos nuevos vive en `versaWYS/config/`. Si existe `versaWYS/kernel/config/config.json` se sigue usando.
- Las rutas se cargan con `Router::loadRoutes()`.
- Los comandos del kernel se descubren junto a su clase, no en una ruta fija.

### Eliminado
- `kernel/autoload.php` y la función global `registerRoutes()`: Composer carga las clases.
- `cli/VersaModuleManager.php` (no tenía uso).
