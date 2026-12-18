@extends('errors.layout', [
    'statusCode' => 503,
    'pageTitle' => 'Servicio temporalmente no disponible.',
    'errorMessage' => 'En este momento no podemos atender tu solicitud. Intentá nuevamente más tarde.',
])
