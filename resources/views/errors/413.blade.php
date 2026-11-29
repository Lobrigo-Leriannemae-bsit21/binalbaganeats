@extends('layouts.portal-auth')

@section('title', 'Files too large')
@section('body_class', 'role-rider')

@section('content')
    <div class="text-center">
        <div class="be-step-icon mx-auto mb-3"><i class="bi bi-file-earmark-arrow-up"></i></div>
        <h1 class="h4 mb-2">Those files are too large</h1>
        <p class="text-muted">
            The files you chose are too large to upload together. Please use smaller photos
            (each document under 5 MB, each photo under 3 MB) and try again.
        </p>
        <button type="button" class="btn btn-primary" onclick="history.back()">Go back</button>
        <p class="small text-muted mt-3 mb-0">You will need to choose your files again.</p>
    </div>
@endsection