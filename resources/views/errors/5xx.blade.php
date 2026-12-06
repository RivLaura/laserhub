@extends('errors.layout', [
    'statusCode' => $exception->getStatusCode(),
    'pageTitle' => 'No pudimos atender tu solicitud.',
    'errorMessage' => 'Intentá nuevamente más tarde.',
])
