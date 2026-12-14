<div>
    <div class="player-topbar">
        <a href="{{ route('tenant.home', $tenant) }}" class="btn btn-outline">&larr; Kembali ke Kursus Saya</a>
    </div>

    <section class="course-banner">
        <h1>{{ $course->title }}</h1>
        @if (filled($course->description))
            <p class="course-banner-desc">{{ $course->description }}</p>
        @endif
        @if ($course->teachers->isNotEmpty())
            <p class="course-banner-meta">Pengajar: {{ $course->teachers->pluck('name')->implode(', ') }}</p>
        @endif

        <div class="progress-block progress-block--banner">
            <div class="progress-header">
                <span>Progres belajar ({{ $progress['completed_items'] }}/{{ $progress['total_items'] }} selesai)</span>
                <span>{{ $progress['percentage'] }}%</span>
            </div>
            <div
                class="progress-track"
                role="progressbar"
                aria-label="Progres belajar {{ $course->title }}"
                aria-valuenow="{{ $progress['percentage'] }}"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div class="progress-fill" style="width: {{ $progress['percentage'] }}%;"></div>
            </div>
        </div>
    </section>

    @if ($modules->isEmpty())
        <div class="empty-state">
            <h2>Belum ada modul</h2>
            <p>Guru sedang menyiapkan modul dan materi untuk kursus ini.</p>
        </div>
    @else
        <div class="player-grid">
            <aside class="player-sidebar" aria-label="Daftar modul dan materi">
                <h2 class="sidebar-heading">Daftar Materi</h2>

                @foreach ($modules as $module)
                    <div class="module-group">
                        <h3 class="module-title">{{ $loop->iteration }}. {{ $module->title }}</h3>

                        @if ($module->materials->isEmpty() && $module->quizzes->isEmpty())
                            <p class="module-empty">Belum ada materi atau kuis di modul ini.</p>
                        @else
                            @if ($module->materials->isNotEmpty())
                                <ul class="material-list">
                                    @foreach ($module->materials as $material)
                                        @php
                                            $isActive = $activeMaterial && $activeMaterial->id === $material->id;
                                            $isCompleted = in_array($material->id, $completedMaterialIds, true);
                                        @endphp
                                        <li>
                                            <button
                                                type="button"
                                                wire:click="selectMaterial({{ $material->id }})"
                                                class="material-item {{ $isActive ? 'is-active' : '' }}"
                                                @if ($isActive) aria-current="page" @endif
                                            >
                                                <span
                                                    class="completion-dot {{ $isCompleted ? 'is-done' : '' }}"
                                                    data-completion-indicator="{{ $isCompleted ? 'done' : 'pending' }}"
                                                    title="{{ $isCompleted ? 'Selesai' : 'Belum selesai' }}"
                                                    aria-label="{{ $isCompleted ? 'Selesai' : 'Belum selesai' }}"
                                                >
                                                    @if ($isCompleted)
                                                        &#10003;
                                                    @endif
                                                </span>
                                                <span class="material-item-text">
                                                    <span class="material-item-title">{{ $material->title }}</span>
                                                    <span class="material-item-type">{{ $material->type->label() }}</span>
                                                </span>
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if ($module->quizzes->isNotEmpty())
                                <ul class="material-list quiz-sidebar-list">
                                    @foreach ($module->quizzes as $quiz)
                                        @php
                                            $isQuizPassed = in_array($quiz->id, $passedQuizIds, true);
                                        @endphp
                                        <li>
                                            <a
                                                href="{{ route('tenant.quizzes.show', ['tenant' => $tenant, 'course' => $course, 'quiz' => $quiz]) }}"
                                                class="material-item quiz-sidebar-item"
                                            >
                                                <span
                                                    class="completion-dot {{ $isQuizPassed ? 'is-done' : '' }}"
                                                    data-quiz-indicator="{{ $isQuizPassed ? 'done' : 'pending' }}"
                                                    title="{{ $isQuizPassed ? 'Lulus' : 'Belum lulus' }}"
                                                    aria-label="{{ $isQuizPassed ? 'Lulus' : 'Belum lulus' }}"
                                                >
                                                    @if ($isQuizPassed)
                                                        &#10003;
                                                    @endif
                                                </span>
                                                <span class="material-item-text">
                                                    <span class="material-item-title">{{ $quiz->title }}</span>
                                                    <span class="material-item-type">
                                                        Kuis &middot; {{ $isQuizPassed ? 'Lulus' : 'Lulus '.$quiz->pass_score.'%' }}
                                                    </span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        @endif
                    </div>
                @endforeach
            </aside>

            <section class="player-viewer" aria-live="polite">
                @if (! $activeMaterial)
                    <div class="empty-state">
                        <h2>Belum ada materi di kursus ini</h2>
                        <p>Materi akan tampil di sini setelah guru menambahkannya ke modul.</p>
                    </div>
                @else
                    <div class="viewer-header">
                        <span class="material-type-badge">{{ $activeMaterial->type->label() }}</span>
                        <h2 class="viewer-title">{{ $activeMaterial->title }}</h2>
                    </div>

                    @if ($activeMaterial->type === \App\Enums\MaterialType::Text)
                        <div class="rich-text">
                            {!! app(\App\Materials\RichText::class)->clean($activeMaterial->body) !!}
                        </div>
                    @elseif ($activeMaterial->type === \App\Enums\MaterialType::Youtube)
                        <div class="video-frame">
                            <x-youtube-embed :video-id="$activeMaterial->youtube_video_id" />
                        </div>
                    @elseif ($activeMaterial->type === \App\Enums\MaterialType::Pdf)
                        @php
                            $pdfUrl = route('tenant.materials.show', ['tenant' => $tenant, 'material' => $activeMaterial]);
                        @endphp
                        <div class="pdf-panel">
                            <div class="pdf-actions">
                                <a href="{{ $pdfUrl }}" target="_blank" rel="noopener" class="btn btn-primary">
                                    Buka / Unduh PDF
                                </a>
                            </div>
                            <iframe
                                src="{{ $pdfUrl }}"
                                title="PDF {{ $activeMaterial->title }}"
                                class="pdf-viewer"
                            ></iframe>
                        </div>
                    @endif

                    @php
                        $isActiveCompleted = in_array($activeMaterial->id, $completedMaterialIds, true);
                    @endphp

                    <div class="player-completion-bar">
                        <button
                            type="button"
                            wire:click="markCompleted"
                            class="btn {{ $isActiveCompleted ? 'btn-complete-done' : 'btn-complete' }}"
                        >
                            @if ($isActiveCompleted)
                                &#10003; Sudah selesai
                            @else
                                Tandai selesai
                            @endif
                        </button>
                    </div>

                    <nav class="player-nav" aria-label="Navigasi materi">
                        <button
                            type="button"
                            wire:click="previousMaterial"
                            class="btn btn-outline"
                            @disabled($previousMaterialId === null)
                        >
                            &larr; Sebelumnya
                        </button>
                        <button
                            type="button"
                            wire:click="nextMaterial"
                            class="btn btn-primary"
                            @disabled($nextMaterialId === null)
                        >
                            Berikutnya &rarr;
                        </button>
                    </nav>
                @endif
            </section>
        </div>
    @endif
</div>
