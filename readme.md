# APG Backup Suite for MainWP

Contributors: artprojectgroup

Donate link: https://artprojectgroup.es/tienda/donacion

Tags: mainwp, backup, backups, incremental backup, management

Requires at least: 6.6

Tested up to: 7.2

Requires PHP: 7.4

Requires Plugins: mainwp

Stable tag: 0.1.2

License: GNU General Public License v3 or later

License URI: https://www.gnu.org/licenses/gpl-3.0.html

Consulta y maneja APG Backup Suite en todos tus sitios hijo de MainWP desde el Dashboard: última copia, próxima copia, destinos, avisos y copias bajo demanda.

## Descripción

**APG Backup Suite for MainWP** es una extensión para [MainWP Dashboard](https://wordpress.org/plugins/mainwp/). Lee lo que **APG Backup Suite** comunica en cada sitio hijo con cada sincronización y permite lanzar copias en esos sitios sin entrar en ellos uno a uno.

### Características

- Una página con todos los sitios: estado de sus copias, versión, última copia, datos nuevos en ella, último trabajo, próxima copia programada, número de copias y espacio ocupado.
- Filtro de sitios por estado: al día, necesitan atención, con fallos, en marcha, sin copias o sin APG Backup Suite.
- Acciones en bloque sobre los sitios seleccionados: actualizar estado, hacer copia ahora (todo, los archivos o la base de datos), cancelar lo que esté en marcha y probar la copia más reciente (necesita la versión completa con la licencia activa en el sitio).
- El navegador procesa los sitios de tres en tres, con progreso y resultado en cada fila. Los sitios que no admiten una acción se saltan indicando el motivo.
- Sistema principal de copia de seguridad de MainWP: elige APG Backup Suite en los ajustes de copia de seguridad, para todos los sitios o solo para algunos, y MainWP usa la fecha real de su última copia para avisarte antes de actualizar.
- Widget en el escritorio de MainWP: sitios al día, los que necesitan atención con su motivo, los que tienen una copia en marcha y los que no tienen APG Backup Suite.
- Columna *Backups* en *Sites -> Manage Sites* con el estado y la última copia de cada sitio, y «actualizar estado» y «hacer copia ahora» en las acciones en bloque de esa tabla.
- Widget en la página de cada sitio: última y próxima copia, destinos, avisos, última prueba de restauración, la lista de copias y botones para hacer copia ahora, probar la más reciente o cancelar.
- Abilities para la API REST y el servidor MCP de MainWP (WordPress 6.9 o superior): listar sitios, consultar el estado de un sitio, listar las copias de un sitio y lanzar una copia.
- Desde el Dashboard no se restaura nada, y nunca le llega ninguna contraseña, clave ni frase de los sitios.
- Respeta los permisos de MainWP Team Control.
- Multilenguaje: inglés y español.

### Requisitos

- MainWP Dashboard en el sitio que hace de Dashboard.
- MainWP Child y APG Backup Suite (gratuita o completa) en cada sitio hijo que quieras gestionar, en una versión que responda a MainWP. La prueba de restauración necesita la versión completa con la licencia activa en el sitio.

### Privacidad

La extensión no llama a ningún servicio externo. Solo habla con tus propios sitios hijo a través de la conexión de MainWP y guarda las cifras que comunican en la base de datos de MainWP Dashboard.

### Traducciones

- Español ([**Art Project Group**](https://artprojectgroup.es/)).
- English ([**Art Project Group**](https://artprojectgroup.es/)).

### Más información

En nuestro sitio web oficial puede obtener más información sobre [**APG Backup Suite for MainWP**](https://artprojectgroup.es/plugins-para-wordpress/apg-backup-suite-for-mainwp).

### Más plugins

Recuerda que puedes encontrar más [plugins para WordPress](https://artprojectgroup.es/plugins-para-wordpress) en [Art Project Group](https://artprojectgroup.es) y en nuestro perfil en [WordPress](http://profiles.wordpress.org/artprojectgroup/).

## Instalación

1. Instálalo en el sitio donde funciona MainWP Dashboard. Puedes:
 - Subir la carpeta `apg-backup-suite-mainwp` al directorio `/wp-content/plugins/` vía FTP.
 - Descargar el ZIP del [último lanzamiento](https://github.com/artprojectgroup/apg-backup-suite-mainwp/releases/latest) y subirlo vía *Plugins -> Añadir nuevo -> Subir* en el Panel de Administración de tu instalación de WordPress.
2. Activar el plugin a través del menú *Plugins* en el Panel de Administración de WordPress.
3. Sincronizar los sitios en MainWP. La página de la extensión está en *Extensions -> APG Backup Suite for MainWP*.
4. Listo, ahora ya puedes disfrutar de él, y si te gusta y te resulta útil, hacer una [*donación*](https://artprojectgroup.es/tienda/donacion).

## Preguntas frecuentes

### Un sitio sale como «No instalado» pero tiene APG Backup Suite activo

La tabla muestra lo que el sitio comunicó en su última sincronización. Sincroniza el sitio, o selecciónalo y ejecuta *Actualizar estado*. El sitio hijo también necesita una versión de APG Backup Suite que responda a MainWP.

### ¿Puedo restaurar una copia desde el Dashboard?

No. La restauración se hace en cada sitio, en APG Backup Suite, donde eliges qué recuperar.

### La copia ha empezado pero la fila sigue mostrando la anterior

Las copias se hacen en segundo plano en cada sitio. Ejecuta *Actualizar estado* pasado un rato para verla en marcha o terminada.

### No veo la columna Backups en Manage Sites

MainWP oculta las columnas nuevas de inicio. Abre *Page Settings* (el icono del engranaje) en *Sites -> Manage Sites* y actívala en *Show columns*.

### ¿Cómo hago que MainWP use APG Backup Suite como sistema de copia?

En los ajustes de copia de seguridad de MainWP, elige *APG Backup Suite* como sistema principal y guarda. Un sitio que use otro plugin puede conservarlo desde los ajustes de ese sitio. MainWP solo comprueba la fecha de la copia en las actualizaciones que lanzas tú, no en las automáticas.

### ¿Funciona si no sincronizo «Others Data» en MainWP?

Las cifras llegan con esa parte de la sincronización. Si está desactivada en los ajustes de sincronización de MainWP, usa *Actualizar estado* para leer cada sitio cuando lo necesites.

## Changelog

### 0.1.2

* Un sitio ya no pasa a «No instalado» al actualizar algo en él desde MainWP: conserva sus datos hasta la siguiente sincronización.

### 0.1.1

* Una web ya no aparece como fallida cuando lo que ha fallado no es una copia, como la conversión de una antigua; el último trabajo dice cuál era.

### 0.1.0

- Versión inicial.
