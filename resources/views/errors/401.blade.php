@extends('errors.layout', [
    'statusCode' => 401,
    'pageTitle' => 'Autenticación requerida.',
    'errorMessage' => 'Necesitás iniciar sesión para acceder a este recurso.',
])
