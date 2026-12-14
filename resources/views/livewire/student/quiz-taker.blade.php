<div>
    <div class="player-topbar">
        <a href="{{ route('tenant.courses.show', ['tenant' => $tenant, 'course' => $course]) }}" class="btn btn-outline">
            &larr; Kembali ke Materi
        </a>
    </div>

    <section class="course-banner">
        <h1>{{ $quiz->title }}</h1>
        <p class="course-banner-meta">Kursus: {{ $course->title }}</p>
        <div class="quiz-banner-chips">
            <span class="quiz-chip">{{ $questionsCount }} soal</span>
            <span class="quiz-chip">Nilai lulus {{ $quiz->pass_score }}%</span>
            <span class="quiz-chip">
                {{ $quiz->duration_minutes !== null ? 'Durasi '.$quiz->duration_minutes.' menit' : 'Tanpa batas waktu' }}
            </span>
            <span class="quiz-chip">
                @if ($quiz->max_attempts === null)
                    Percobaan tak terbatas
                @else
                    Sisa percobaan: {{ $remainingAttempts ?? 0 }}/{{ $quiz->max_attempts }}
                @endif
            </span>
        </div>
    </section>

    @if ($errorMessage)
        <div class="quiz-alert-error" role="alert">
            {{ $errorMessage }}
        </div>
    @endif

    @if ($activeAttempt && $activeQuestions !== [])
        @php
            $currentQuestion = $activeQuestions[$currentQuestionIndex] ?? $activeQuestions[0];
            $currentQuestionId = (int) $currentQuestion['id'];
            $chosenOptionId = $selectedOptions[$currentQuestionId] ?? null;
            $answeredCount = count($selectedOptions);
        @endphp

        <div class="quiz-shell">
            <div class="quiz-toolbar">
                <div class="quiz-progress-summary">
                    Soal {{ $currentQuestionIndex + 1 }} dari {{ count($activeQuestions) }} &middot; Terjawab {{ $answeredCount }}/{{ count($activeQuestions) }}
                </div>
                @if ($deadlineIso !== null)
                    <div
                        class="quiz-timer"
                        data-quiz-deadline="{{ $deadlineIso }}"
                        id="quiz-countdown"
                        aria-live="off"
                    >
                        Batas waktu aktif
                    </div>
                @endif
            </div>

            <nav class="quiz-nav-dots" aria-label="Navigasi nomor soal">
                @foreach ($activeQuestions as $idx => $qItem)
                    @php
                        $isAnswered = isset($selectedOptions[(int) $qItem['id']]);
                        $isCurrent = $idx === $currentQuestionIndex;
                    @endphp
                    <button
                        type="button"
                        wire:click="goToQuestion({{ $idx }})"
                        class="quiz-nav-dot {{ $isCurrent ? 'is-current' : '' }} {{ $isAnswered ? 'is-answered' : '' }}"
                        aria-label="Soal {{ $idx + 1 }}"
                    >
                        {{ $idx + 1 }}
                    </button>
                @endforeach
            </nav>

            <article class="quiz-question-card">
                <h2 class="quiz-question-title">{{ $currentQuestionIndex + 1 }}. {{ $currentQuestion['body'] }}</h2>

                <div class="quiz-options" role="radiogroup" aria-label="Pilihan jawaban soal {{ $currentQuestionIndex + 1 }}">
                    @foreach ($currentQuestion['options'] as $option)
                        @php
                            $isSelected = $chosenOptionId !== null && (int) $chosenOptionId === (int) $option['id'];
                        @endphp
                        <button
                            type="button"
                            wire:click="selectOption({{ $currentQuestionId }}, {{ (int) $option['id'] }})"
                            class="quiz-option-btn {{ $isSelected ? 'is-selected' : '' }}"
                            aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                        >
                            <span class="quiz-option-bullet">{{ chr(65 + $loop->index) }}</span>
                            <span class="quiz-option-text">{{ $option['body'] }}</span>
                        </button>
                    @endforeach
                </div>
            </article>

            <div class="player-nav">
                <button
                    type="button"
                    wire:click="previousQuestion"
                    class="btn btn-outline"
                    @disabled($currentQuestionIndex <= 0)
                >
                    &larr; Sebelumnya
                </button>

                @if ($currentQuestionIndex < count($activeQuestions) - 1)
                    <button
                        type="button"
                        wire:click="nextQuestion"
                        class="btn btn-primary"
                    >
                        Berikutnya &rarr;
                    </button>
                @endif

                <button
                    type="button"
                    wire:click="submitQuiz"
                    class="btn btn-complete"
                >
                    Kumpulkan Jawaban
                </button>
            </div>
        </div>

        @if ($deadlineIso !== null)
            @script
            <script>
                (() => {
                    const el = document.getElementById('quiz-countdown');
                    if (!el || el.dataset.bound === '1') return;
                    el.dataset.bound = '1';
                    const deadline = Date.parse(el.dataset.quizDeadline);
                    if (Number.isNaN(deadline)) return;

                    const tick = () => {
                        const remainingSec = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
                        const mins = String(Math.floor(remainingSec / 60)).padStart(2, '0');
                        const secs = String(remainingSec % 60).padStart(2, '0');
                        el.textContent = `Sisa waktu: ${mins}:${secs}`;
                        if (remainingSec <= 0) {
                            clearInterval(timer);
                            $wire.submitQuiz();
                        }
                    };
                    tick();
                    const timer = setInterval(tick, 1000);
                })();
            </script>
            @endscript
        @endif
    @elseif ($reviewData !== null)
        <section class="quiz-result-card">
            <div class="quiz-result-head">
                <div>
                    <span class="quiz-status-badge {{ $reviewData['passed'] ? 'is-passed' : 'is-failed' }}">
                        {{ $reviewData['passed'] ? 'Lulus' : 'Belum Lulus' }}
                    </span>
                    <h2 class="quiz-result-score">Skor Kamu: {{ $reviewData['score'] }}%</h2>
                    <p class="quiz-result-detail">
                        Benar {{ $reviewData['correct_count'] }} dari {{ $reviewData['total_count'] }} soal
                        &middot; Nilai minimal lulus {{ $reviewData['pass_score'] }}%
                    </p>
                </div>

                <div class="quiz-result-actions">
                    @if ($canRetry && $questionsCount > 0)
                        <button type="button" wire:click="startAttempt" class="btn btn-primary">
                            Ulangi Kuis
                        </button>
                    @elseif ($remainingAttempts === 0)
                        <span class="quiz-limit-note">Batas percobaan habis</span>
                    @endif

                    <a href="{{ route('tenant.courses.show', ['tenant' => $tenant, 'course' => $course]) }}" class="btn btn-outline">
                        Kembali ke Materi
                    </a>
                </div>
            </div>

            <div class="quiz-review-list">
                @foreach ($reviewData['questions'] as $qReview)
                    <article class="quiz-review-item {{ $qReview['is_correct'] ? 'is-correct' : 'is-wrong' }}">
                        <div class="quiz-review-header">
                            <h3>{{ $loop->iteration }}. {{ $qReview['body'] }}</h3>
                            <span class="quiz-review-tag {{ $qReview['is_correct'] ? 'is-correct' : 'is-wrong' }}">
                                {{ $qReview['is_correct'] ? 'Benar' : 'Salah' }}
                            </span>
                        </div>

                        <ul class="quiz-review-options">
                            @foreach ($qReview['options'] as $opt)
                                @php
                                    $classes = [];
                                    if ($opt['is_correct']) {
                                        $classes[] = 'is-answer-key';
                                    }
                                    if ($opt['is_selected'] && ! $opt['is_correct']) {
                                        $classes[] = 'is-wrong-choice';
                                    }
                                @endphp
                                <li class="quiz-review-option {{ implode(' ', $classes) }}">
                                    <span>{{ $opt['body'] }}</span>
                                    <span class="quiz-review-badges">
                                        @if ($opt['is_selected'])
                                            <span class="quiz-mini-pill">Pilihanmu</span>
                                        @endif
                                        @if ($opt['is_correct'])
                                            <span class="quiz-mini-pill is-key">Jawaban Benar</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>

            @if ($completedAttempts->count() > 1)
                <div class="quiz-history">
                    <h3>Riwayat Percobaan ({{ $completedAttempts->count() }})</h3>
                    <div class="quiz-history-list">
                        @foreach ($completedAttempts as $history)
                            <button
                                type="button"
                                wire:click="viewAttempt({{ $history->id }})"
                                class="quiz-history-btn {{ $viewingAttempt && $viewingAttempt->id === $history->id ? 'is-active' : '' }}"
                            >
                                Percobaan #{{ $completedAttempts->count() - $loop->index }}:
                                {{ $history->score }}% ({{ $history->passed ? 'Lulus' : 'Belum Lulus' }})
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    @else
        <section class="empty-state">
            @if ($questionsCount === 0)
                <h2>Belum ada soal di kuis ini</h2>
                <p>Guru sedang menyiapkan soal untuk kuis ini. Silakan kembali ke materi lainnya.</p>
            @elseif (! $canRetry)
                <h2>Batas percobaan sudah habis</h2>
                <p>Kamu sudah menggunakan seluruh kesempatan untuk mengerjakan kuis ini.</p>
            @else
                <h2>Siap mengerjakan kuis?</h2>
                <p>
                    Terdapat {{ $questionsCount }} soal pilihan ganda dengan nilai minimal lulus {{ $quiz->pass_score }}%.
                    @if ($quiz->duration_minutes !== null)
                        Timer {{ $quiz->duration_minutes }} menit akan dimulai setelah kamu menekan tombol di bawah.
                    @endif
                </p>
                <button type="button" wire:click="startAttempt" class="btn btn-primary" style="margin-top: 14px;">
                    Mulai Kuis
                </button>
            @endif
        </section>
    @endif
</div>
