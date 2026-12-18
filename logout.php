<?php
/**
 * Cerrar sesión
 */
require_once 'config/config.php';

if (isset($_SESSION['username'])) {
    logActividad('LOGOUT', "Usuario {$_SESSION['username']} ha cerrado sesión");
}

session_unset();
session_destroy();
header("Location: index.php");
exit;
