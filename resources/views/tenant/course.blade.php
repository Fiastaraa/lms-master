@extends('layouts.student')

@section('title', $course->title)

@section('content')
    <livewire:student.course-player :tenant-id="$tenant->id" :course-id="$course->id" />
@endsection
