@extends('layouts.student')

@section('title', $quiz->title.' - '.$course->title)

@section('content')
    <livewire:student.quiz-taker :tenant-id="$tenant->id" :course-id="$course->id" :quiz-id="$quiz->id" />
@endsection
