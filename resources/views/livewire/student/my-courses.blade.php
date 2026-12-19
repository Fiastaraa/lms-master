<section aria-labelledby="kursus-saya-heading">
    <div class="student-summary-grid" aria-label="Ringkasan belajar">
        <div class="student-stat-card">
            <span class="student-stat-icon" aria-hidden="true">📚</span>
            <span class="student-stat-label">Kursus berjalan</span>
            <strong class="student-stat-value">{{ $courses->count() }}</strong>
        </div>

        <div class="student-stat-card">
            <span class="student-stat-icon" aria-hidden="true">📈</span>
            <span class="student-stat-label">Rata-rata progres</span>
            <strong class="student-stat-value">{{ $averageProgress }}%</strong>
        </div>

        <div class="student-stat-card">
            <span class="student-stat-icon" aria-hidden="true">🏆</span>
            <span class="student-stat-label">Nilai kuis terakhir</span>
            @if ($latestQuiz !== null)
                <strong class="student-stat-value">{{ $latestQuiz['score'] }}%</strong>
                <span class="student-stat-meta">
                    {{ $latestQuiz['quiz_title'] }} &middot; {{ $latestQuiz['passed'] ? 'Lulus' : 'Belum Lulus' }}
                </span>
            @else
                <strong class="student-stat-value">Belum ada</strong>
                <span class="student-stat-meta">Selesaikan kuis untuk melihat nilai.</span>
            @endif
        </div>
    </div>

    <div class="section-heading">
        <h2 id="kursus-saya-heading">Kursus Saya</h2>
        <span class="courses-count-pill">{{ $courses->count() }} kursus</span>
    </div>

    @if ($courses->isEmpty())
        <div class="empty-state">
            <h3>Belum ada kursus aktif</h3>
            <p>Kamu belum terdaftar di kursus mana pun. Hubungi admin atau guru bimbel untuk mulai belajar.</p>
        </div>
    @else
        <div class="course-grid">
            @foreach ($courses as $course)
                @php
                    $coverUrl = $course->coverUrl();
                    $teacherNames = $course->teachers->pluck('name')->implode(', ');
                    $progressPercent = $progressByCourse[$course->id] ?? 0;
                @endphp
                <article class="course-card">
                    @if ($coverUrl)
                        <img class="course-cover" src="{{ $coverUrl }}" alt="Sampul {{ $course->title }}">
                    @else
                        <div class="course-cover-placeholder" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr(trim($course->title), 0, 2)) }}
                        </div>
                    @endif

                    <div class="course-card-body">
                        <h3 class="course-card-title">{{ $course->title }}</h3>

                        @if (filled($course->description))
                            <p class="course-card-desc">{{ \Illuminate\Support\Str::limit($course->description, 110) }}</p>
                        @endif

                        <div class="course-meta">
                            <span class="course-meta-chip">{{ $course->modules_count }} modul</span>
                            <span class="course-meta-chip">{{ $course->materials_count }} materi</span>
                            @if ($teacherNames !== '')
                                <span class="course-meta-chip">Guru: {{ $teacherNames }}</span>
                            @endif
                            @if (isset($latestQuizByCourse[$course->id]))
                                <span class="course-meta-chip">
                                    Kuis terakhir: {{ $latestQuizByCourse[$course->id]['score'] }}%
                                </span>
                            @endif
                        </div>

                        <div class="progress-block">
                            <div class="progress-header">
                                <span>Progres belajar</span>
                                <span>{{ $progressPercent }}%</span>
                            </div>
                            <div
                                class="progress-track"
                                role="progressbar"
                                aria-label="Progres {{ $course->title }}"
                                aria-valuenow="{{ $progressPercent }}"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            >
                                <div class="progress-fill" style="width: {{ $progressPercent }}%;"></div>
                            </div>
                        </div>

                        <a
                            href="{{ route('tenant.courses.show', ['tenant' => $tenant, 'course' => $course]) }}"
                            class="btn btn-primary"
                            style="margin-top: 8px; width: 100%;"
                        >
                            Buka kursus
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
