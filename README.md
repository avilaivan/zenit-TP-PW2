# ZENIT · Llegá a tu zenit

Juego de preguntas y respuestas — **Programación Web 2 · UNLaM**.
PHP + MySQL con MVC propio (sin frameworks) y vistas Mustache. Responsive: la misma web funciona en celular y escritorio.

## Alcance

| Incluido | En mantenimiento (más adelante) |
|---|---|
| Registro (nombre completo, usuario, email, contraseña, año, sexo, país/ciudad con mapa) + **código de 6 dígitos al mail** | ZENIT+ |
| Login con usuario o email · **¿Olvidaste tu contraseña?** (código al mail → contraseña nueva) | Juego online entre jugadores |
| Perfil estilo Steam: foto, ubicación con mapa, nivel **1 → Z**, elo, % por categoría, QR | Trampitas |
| Menú ⋮: editar perfil, contraseña con código al mail, cerrar sesión, eliminar cuenta con código al mail | |
| Juego **individual (offline)**: ruleta, vidas, letras Z·E·N·I·T, categoría Z | |
| **Ranking** por elo: global (todos los países) o de un país, con podio y tu puesto | |
| **Crear pregunta**: los jugadores proponen preguntas (categoría + 6 respuestas) | |
| **Panel de administración** (solo rol admin): reportes, propuestas, preguntas (editar / desactivar), actividad, usuarios y roles, **banear / desbanear / eliminar cuentas** | |
| **Buscar jugadores** por nombre de usuario (lupa arriba) para ver su perfil y estadísticas | |
| 8 categorías × 40 preguntas = **320** (6 opciones, por tiempo) | |

## Roles

| Rol | Qué hace | Cómo se asigna |
|---|---|---|
| **Jugador** | Juega, ve el ranking, busca perfiles y propone preguntas | Toda cuenta nueva |
| **Editor** | Panel **Editor**: ABM de preguntas (paginado) y categorías, preguntas reportadas (aprobar o dar de baja) y preguntas sugeridas (aprobar o rechazar) | Solo por SQL |
| **Admin** | Panel **Admin**: indicadores, gráficos y tablas (aciertos por jugador, países, sexo, edad), filtro por día/semana/mes/año e impresión; actividad de los jugadores | Solo por SQL |

- Cuentas iniciales: **admin / Zenit#Admin2026** y **editor / Zenit#Editor2026** (cambiá las contraseñas después de entrar).
- Editor y admin pueden jugar, pero **no rankean** y su perfil es privado.
- Para darle un rol a otra cuenta: `UPDATE usuario SET rol = 'editor' WHERE nombre_usuario = 'juan';`
- Si alguien sin el rol pega la URL de `/editor` o `/admin`, vuelve al inicio (o al login si no inició sesión).

## Ranking mensual (temporadas)

El ranking suma los puntos de las partidas **del mes actual**: el 1.º de cada mes todos arrancan de cero. No se borra nada (los meses anteriores se pueden ver con el selector de temporada). El nivel (habilidad) sí se calcula con toda la historia del jugador.

## Seguridad

- Toda la partida vive en el servidor (sesión): el navegador nunca recibe la respuesta correcta antes de responder, y los puntos los suma solo el servidor. El reloj de 20 s también lo controla el servidor.
- Consultas preparadas (PDO) en todo el código; los ORDER BY usan listas cerradas.
- Mustache escapa todo lo que se muestra (sin `{{{ }}}`); el juego usa `textContent`.
- Formularios del Panel y de "Crear pregunta" con token CSRF; acciones solo por POST; la API del juego solo acepta JSON.
- Cookie de sesión `HttpOnly`, `SameSite=Lax` y `Secure` con HTTPS; modo estricto de sesiones; la sesión se cierra sola si la cuenta se borra, la banean o cambia la contraseña.
- Login: 5 contraseñas mal seguidas → la cuenta queda bloqueada 10 minutos.
- Cabeceras `X-Frame-Options`, `X-Content-Type-Options` y `Referrer-Policy`; en producción no se muestran errores de PHP.
- Fotos: se revisa el contenido real, se re-guardan como JPG con nombre aleatorio y la carpeta no ejecuta scripts.
- Cuenta inicial: **admin** / **Zenit#Admin2026** (cambiá la contraseña después de entrar).

## Cómo se juega

1. **Jugar** → la ruleta (estilo apertura de caja) pasa las categorías de derecha a izquierda.
2. Si sale una **categoría**: 3 preguntas de esa categoría. Hay que acertar **mínimo 2**; si no, perdés **1 vida** (empezás con 3).
3. Cada **3 rondas superadas** se desbloquea una **ronda de letra**: 3 preguntas de 3 categorías distintas. Si acertás **2 de 3**, elegís **una letra o un corazón**.
4. La **categoría Z** sale muy pocas veces (1,5 %, sube +0,1 % por cada acierto, tope 5 %). Si te toca, vas directo a elegir letra o corazón.
5. Ganás al juntar **Z·E·N·I·T**. Perdés al quedarte sin vidas. Las categorías nunca se eliminan.

Todas las reglas numéricas están en `app/service/ReglasJuego.php`; los niveles 1–Z en `app/service/NivelService.php`.

## Instalación local (XAMPP)

1. El proyecto va en `C:\xampp\htdocs\ZENIT-TPW2` (cualquier nombre de carpeta funciona).
2. En phpMyAdmin creá la base `zenit`, entrá a ella → **Importar** → `app/sql/zenit.sql` (tablas, preguntas y la cuenta admin).
3. Copiar `config/config.example.ini` como `config/config.ini`, revisar la base y **completar el mail** (ver abajo).
4. Abrir **http://localhost/ZENIT-TPW2/**

Cuenta de administrador: **admin** / **Zenit#Admin2026**. Los jugadores se crean su cuenta desde **Crear cuenta**.

> Requisitos: Apache con `mod_rewrite` (viene activo en XAMPP) y PHP 8.0 o superior.

### Mails (Gmail)

Los códigos (registro, cambio y recuperación de contraseña, baja de cuenta) y los avisos llegan por mail con el logo de ZENIT.

0. Usá una **cuenta de Gmail propia de ZENIT** (no tu mail personal): es el remitente que ven todos los jugadores.
1. En esa cuenta de Google activá la **verificación en 2 pasos**.
2. Creá una **contraseña de aplicación** en https://myaccount.google.com/apppasswords (16 letras).
3. En `config/config.ini` completá `smtp_usuario` y `mail_remitente` con tu Gmail, y `smtp_clave` con esa contraseña.
4. Probalo desde la carpeta del proyecto:
   ```
   C:\xampp\php\php.exe herramientas\probar_mail.php tucorreo@gmail.com
   ```

**Que no lleguen a spam:** usá el mismo Gmail en `smtp_usuario` y `mail_remitente` (Gmail los firma con SPF/DKIM solo si coinciden). Los mails salen con versión HTML + texto plano. El Gmail de ZENIT es nuevo: los primeros mails pueden caer en spam hasta que algunos destinatarios toquen **"No es spam"** o agreguen el remitente a sus contactos.

**Si da error de TLS/certificados en XAMPP:** descargá `cacert.pem` de https://curl.se/ca/cacert.pem,
guardalo en `C:\xampp\php\extras\ssl\cacert.pem` y en `C:\xampp\php\php.ini` poné
`openssl.cafile="C:\xampp\php\extras\ssl\cacert.pem"`. Reiniciá Apache.
(Último recurso, solo en tu PC: `smtp_verificar_ssl = 0` en config.ini.)

### Carpeta `media`

Logo, favicon, fondos y emoji de cada categoría se cambian sin tocar código.
Ver `media/LEEME.md`.

## Deploy (GitHub → InfinityFree)

Cada `git push` a `main` sube la web a InfinityFree por FTP (`.github/workflows/deploy.yml`).

1. En GitHub → **Settings → Secrets and variables → Actions** cargá `FTP_SERVER` (`ftpupload.net`), `FTP_USERNAME` (`if0_…`) y `FTP_PASSWORD` (contraseña de la cuenta de hosting).
2. En InfinityFree creá una base MySQL, entrá con su phpMyAdmin y importá `app/sql/zenit.sql`.
3. Con el File Manager creá `htdocs/config/config.ini` (copiá `config.example.ini`) con los datos de esa base. Ese archivo nunca se sube desde GitHub.

### Pasar una base existente a la entrega 2

`app/sql/entrega2.sql` crea las tablas nuevas (`respuesta`, `pregunta_sugerida`), deja los roles en jugador/admin y suma el código "recuperar". **Borra todas las cuentas** (y sus partidas, estadísticas y reportes) y deja solo la cuenta **admin**. Las preguntas no se tocan. Importalo una vez en XAMPP y una vez en InfinityFree.

### Entrega 3 (baneos y bloqueo del login)

`app/sql/entrega3.sql` agrega columnas a `usuario` (baneo y bloqueo por intentos fallidos). No borra nada y se puede importar más de una vez. Importalo **después** de `entrega2.sql`.

### Entrega 4 (rol editor, métricas del admin, ranking mensual)

`app/sql/entrega4.sql` agrega el rol `editor` (y su cuenta), la baja de categorías, la fecha de creación de las preguntas y un índice para el ranking del mes. No borra nada y se puede importar más de una vez. Importalo **después** de `entrega2.sql` y `entrega3.sql`.

### Sumar preguntas sin borrar cuentas

`app/sql/preguntas_extra.sql` agrega solo las preguntas nuevas a una base que ya funciona (XAMPP o InfinityFree): phpMyAdmin → entrá a la base → **Importar**. No borra cuentas ni partidas, y si se importa dos veces no duplica nada. `zenit.sql` ya las trae para una instalación desde cero.

`app/sql/historial_preguntas.sql` crea la tabla `pregunta_vista`: guarda qué preguntas vio cada jugador para que no se le repitan hasta haber visto todas las de esa categoría. Importala **antes** de subir el código que la usa.

## Estructura

```
index.php              Front controller (todas las URLs pasan por acá)
.htaccess              URLs limpias y bloqueo de carpetas internas
app/
  Configuration.php    Contenedor de dependencias (arma cada objeto)
  controller/          Reciben la petición y eligen la vista / JSON
  model/               Consultas SQL (siempre preparadas)
  service/             Reglas de negocio (juego, niveles, verificación…)
  view/                Plantillas Mustache (layout + páginas)
  sql/zenit.sql        Base de datos completa
helper/                Router, Request, Session, Url, MyDatabase, mailers…
public/                CSS, JS y fotos subidas
media/                 Logo, favicon, fondos y emojis de categorías (editable)
herramientas/          probar_mail.php (prueba del SMTP por consola)
config/                config.ini (no se sube a Git)
vendor/mustache        Motor de plantillas
```

### Principios SOLID aplicados

- **S** — cada clase tiene una sola responsabilidad (`ValidadorRegistro`, `FotoPerfilService`, `RuletaService`, `NivelService`…).
- **O** — los niveles y reglas se cambian editando tablas/constantes, sin tocar la lógica.
- **L / I** — `MailerInterface` con dos implementaciones intercambiables (`SmtpMailer`, `LogMailer`); `CorreoService` arma los mails sin saber cómo se envían.
- **D** — los controllers reciben sus dependencias por constructor desde `Configuration`; nadie hace `new` de lo que usa.

### Seguridad

- Toda la lógica y validación está en el servidor. La respuesta correcta **nunca** se manda al navegador antes de responder; el reloj también se controla en el servidor.
- Contraseñas con `password_hash()`, consultas preparadas con PDO, cookie de sesión `HttpOnly` + `SameSite=Lax`.
- Las fotos se validan por su contenido real, se normalizan a 512×512 y se guardan con nombre aleatorio.
- Los códigos por mail tienen propósito (registro / contraseña / baja), vencen a los 15 minutos y se bloquean tras 5 intentos.

### Librerías externas (por CDN, a consultar con la cátedra)

- Google Fonts (Inter) · Leaflet + OpenStreetMap/CARTO (mapa) · Nominatim y Photon (búsqueda de ciudades) · qrcodejs (QR del perfil).
