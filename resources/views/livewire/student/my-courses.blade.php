<section aria-labelledby="kursus-saya-heading">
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
                            @if ($teacherNames !== '')
                                <span class="course-meta-chip">Guru: {{ $teacherNames }}</span>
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
