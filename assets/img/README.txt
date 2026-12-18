Carpeta para recursos gráficos del sistema.

LOGO
====
Por defecto, el sistema carga el logo desde https://www.plan-ito.es/logo.png
(URL configurada en config/config.php → constante APP_LOGO).

Si prefieres alojar el logo en local (recomendable para que el sistema funcione
sin internet o si cambias de dominio):

  1. Pon el archivo logo.png aquí (assets/img/logo.png)
  2. Edita config/config.php y cambia:
        define('APP_LOGO', 'https://www.plan-ito.es/logo.png');
     por:
        define('APP_LOGO', 'assets/img/logo.png');

NOTA: las rutas se construyen relativas a la página actual con $base_path
en algunos sitios. Si lo prefieres absoluto, usa /sistema_pagos/assets/img/logo.png
