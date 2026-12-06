@extends('layouts.app')
@section('title', $p->name.' · AI Builds My Website')
@section('content')
@php
    $step = request('step') ?: ($p->status === 'editing' ? 'edit' : ($p->status === 'review' ? 'review' : 'start'));
    if ($step === 'edit' && $p->sections->isEmpty()) $step = 'review';
    $steps = ['start' => '1 · Inputs', 'review' => '2 · Review facts', 'edit' => '3 · Edit & publish'];
    $reached = ['start' => true, 'review' => $p->status !== 'draft', 'edit' => $p->sections->isNotEmpty()];
@endphp

<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">{{ $p->name }} <span class="font-normal text-slate-500">· {{ $p->city }}</span></h1>
        @if ($p->publicUrl())
            <a href="{{ $p->publicUrl() }}" target="_blank" class="text-sm text-green-700 hover:underline">● Live: {{ $p->publicUrl() }}</a>
        @endif
    </div>
    <nav class="flex gap-1 rounded-lg bg-white p-1 text-sm shadow-sm ring-1 ring-slate-200">
        @foreach ($steps as $k => $label)
            @if ($reached[$k])
                <a href="{{ route('projects.show', [$p, 'step' => $k]) }}" class="rounded-md px-3 py-1.5 {{ $step === $k ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">{{ $label }}</a>
            @else
                <span class="rounded-md px-3 py-1.5 text-slate-300">{{ $label }}</span>
            @endif
        @endforeach
    </nav>
</div>

@if ($step === 'start')
    @include('project.start')
@elseif ($step === 'review')
    @include('project.review')
@else
    @include('project.edit')
@endif
@endsection
