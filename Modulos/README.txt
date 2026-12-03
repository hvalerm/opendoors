ESTRUCTURA DE MODULOS

El panel reside en ModoOrquestista\Orquestista.php; las rutas
del panel y de sus paginas usan el prefijo ModoOrquestista.

Cada modulo reside en Modulos\<nombre exacto de modulos.nombreModulo>.
La coincidencia distingue mayusculas y minusculas incluso en Windows.
Cada carpeta contiene menuLateral.php, Nucleo y Configuracion.
Cada modulo tiene Nucleo\util\db.php para configurar su propia base de
datos. GESTALO tiene la conexion preparada, sin paginas funcionales aun.

La tabla empresas no necesita licenciaExpira. El inicio de sesion no depende
de licencias; la vigencia se comprueba por empresa y modulo. Orquestista
muestra primero las empresas habilitadas vinculadas a la cuenta y, dentro de
cada una, sus modulos y su configuracion. Una empresa sin modulos asignados
muestra un aviso;
solo se muestran empresas cuyo vinculo empresas_cuentas.habilitado = 1.
Una cuenta habilitada sin ningun vinculo puede iniciar sesion y ver el panel
sin empresas ni modulos. Si existen vinculos pero ninguno esta habilitado
junto con su empresa, se rechaza la sesion. Deshabilitar un vinculo no
revoca el acceso a otras empresas; sus paginas validan el vinculo en cada
peticion. Startup no reactiva vinculaciones deshabilitadas.
si la licencia del modulo ha vencido, el grupo muestra el aviso de vencimiento
sin exponer sus opciones. OpenDoors exige licenciaExpira futura en UTC;
los demas modulos conservan la comprobacion hasta el final de la fecha.
Cada menuLateral.php devuelve una funcion que recibe
el registro del modulo (incluido idEmpresa) y el nombre de la web. Debe
construir sus opciones para la empresa recibida, no para la empresa de sesion.
La funcion devuelve un arreglo con:

- principal: [titulo, icono SVG (path), hijos, pagina opcional, clave opcional]
- configuracion: [titulo, hijos, pagina opcional, clave, icono SVG (path)]
- prioridad opcional: numero menor aparece antes; el valor por defecto es 1.
- script opcional: URL del JavaScript del modulo, relativa a Orquestista.
- guia opcional: ruta absoluta a un fragmento PHP para la pagina de inicio.

Cada hijo es [titulo, hijos, pagina, clave, icono SVG, mensaje de lista
vacia, ID de lista, icono SVG de elementos dinamicos]; los ultimos campos
son opcionales. El icono dinamico se expone en data-lista-icono. Una pagina puede
apuntar a ../Modulos/Nombre/Nucleo/pagina.php o a Configuracion. Se muestra
en un iframe y se le agrega embed=1. Las claves de navegacion deben ser
unicas. Veanse OpenDoors\menuLateral.php y GESTALO\menuLateral.php.

Un modulo habilitado sin carpeta o menu se muestra como no disponible y
se registra el problema. Los archivos del modulo deben comprobar la sesion,
los permisos de empresa y la habilitacion del modulo cuando corresponda:
ocultar el menu no protege por si solo sus URL.
Las paginas privadas deben comprobar tambien la empresa vinculada, la
habilitacion y la licencia con empresaModulo(nombreModulo), despues de
requerirSesion(). Deben conservar el parametro empresa en enlaces, formularios,
redirecciones y consultas posteriores, sin confiar en el valor sin validarlo.
En OpenDoors, las vistas y la validacion de licencia tambien restringen
las API de dispositivos y los enlaces publicos de empresas sin licencia vigente.

modulos.habilitado es el interruptor global: si vale 0, bloquea el panel,
las paginas directas, los enlaces publicos y las API de dispositivos,
aunque empresas_modulos este habilitado y la licencia siga vigente.
El panel no ejecuta el menu del modulo deshabilitado. Muestra un aviso y
el acceso al WhatsApp de soporte (soporte.idSoporte = 1); si falta el
telefono, informa que el contacto no esta disponible. Las API responden
403 en JSON. Toda nueva entrada publica de un modulo debe comprobar
requerirModuloGlobal() antes de operar. No se modifican datos ni ordenes
ya emitidas al deshabilitar: el seguimiento temporal existente puede
resolver su vencimiento, pero las API no reciben ni confirman ordenes.

Las rutas web anteriores de OpenDoors siguen funcionando por las reglas de
.htaccess; las API y el acceso publico mantienen sus rutas mediante archivos
de entrada. El servidor debe permitir mod_rewrite y AllowOverride. Las
aperturas se resuelven al recibir peticiones, sin proceso permanente; ver
migraciones\seguimiento_aperturas.txt para el despliegue y sus limitaciones.

UTILIDADES GENERALES

Las implementaciones comunes estan agrupadas en util\BaseDatos, Correo,
Configuracion, Cuentas, Seguridad y Soporte. La configuracion de
la URL publica se configura mediante la variable de entorno obligatoria
URL_BASE, por ejemplo opendoors.onrender.com o http://localhost/OpenDoors_V2.
Si no incluye protocolo, se usa https://; un http:// o https:// explicito se
conserva. No admite credenciales, parametros ni fragmento.
util\Configuracion\DatosWeb.php construye
las rutas a partir de ella y elimina la barra final. Las conexiones
de empresas, OpenDoors y GESTALO usan UTC (+00:00). Las fechas existentes deben
adaptarse antes de utilizar esta configuracion; no se convierten solas.
PHP conserva America/Guayaquil como zona predeterminada. Las conexiones
MySQL no cargan un certificado CA local ni verifican el certificado del
servidor.

util\BaseDatos\conexion_mysql.php concentra la creacion y configuracion
de conexiones. No duplicar esa logica dentro de los modulos:
- util\BaseDatos\db.php: getPDO(), variable DB_NAME_EMPRESAS.
- Modulos\OpenDoors\Nucleo\util\db.php: getOpenDoorsPDO(), DB_NAME_OPENDOORS.
- Modulos\GESTALO\Nucleo\util\db.php: getGestaloPDO(), DB_NAME_GESTALO.
Los nombres se configuran mediante variables de entorno; no se crean bases
ni se ejecutan migraciones al incluir estos archivos. Cada acceso PDO
conserva una unica conexion estatica por peticion o proceso PHP, creada solo
al llamar a la funcion. require_once carga las utilidades comunes una sola
vez. Las funciones propias del modulo usan nombres distintos para evitar
colisiones. Nuevas paginas de modulo deben incluir su Nucleo\util\db.php;
la conexion de empresas se usa aparte cuando se necesitan cuentas o permisos.

Las referencias PHP y los comandos externos deben usar las rutas de las
subcarpetas; las rutas anteriores en la raiz de util ya no existen.
Docker inicia Apache directamente.
