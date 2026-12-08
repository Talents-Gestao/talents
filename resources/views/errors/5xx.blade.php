{{--
    Reserva para os códigos 5xx sem view própria (ex.: 502, 504). Sem ela, o Laravel cai na página genérica do Symfony.
    Só usa o layout mínimo do Laravel: nada de sessão, usuário ou banco.
--}}
@extends('errors::minimal')

@section('title', 'Serviço indisponível')
@section('code', $exception->getStatusCode())
@section('message', 'Serviço indisponível no momento')
