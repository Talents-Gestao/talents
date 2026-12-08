{{--
    Reserva para os códigos 4xx sem view própria (ex.: 405). Sem ela, o Laravel cai na página genérica do Symfony.
    Só usa o layout mínimo do Laravel: nada de sessão, usuário ou banco (vale também com o banco do inquilino fora do ar).
--}}
@extends('errors::minimal')

@section('title', 'Não foi possível concluir a solicitação')
@section('code', $exception->getStatusCode())
@section('message', 'Não foi possível concluir a solicitação')
