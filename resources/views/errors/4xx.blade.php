@extends('errors.layout', [
    'statusCode' => $exception->getStatusCode(),
    'pageTitle' => 'No se pudo completar la solicitud.',
    'errorMessage' => 'Volvé al inicio e intentá realizar la operación nuevamente.',
])
