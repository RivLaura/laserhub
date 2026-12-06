@extends('errors.layout', [
    'statusCode' => 403,
    'pageTitle' => 'Acceso no autorizado.',
    'errorMessage' => 'No tenés los permisos necesarios para acceder a esta página.',
])
