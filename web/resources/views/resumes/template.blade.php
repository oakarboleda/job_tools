<article aria-label="Résumé">
    <header class="border-b border-slate-300 pb-4">
        <h1 class="text-3xl font-semibold">{{ $fullName ?: $targetTitle }}</h1>
        @if ($fullName)
            <p class="mt-1 font-medium">{{ $targetTitle }}</p>
        @endif
        @if ($contactLine)
            <p class="mt-2 break-words text-sm">{{ $contactLine }}</p>
        @endif
    </header>

    @if ($professionalSummary)
        <section class="mt-5">
            <h2 class="mb-2 text-lg font-semibold">Professional Summary</h2>
            <p class="whitespace-pre-line text-sm">{{ $professionalSummary }}</p>
        </section>
    @endif

    @if ($experience)
        <section class="mt-5">
            <h2 class="mb-4 text-lg font-semibold">Experience</h2>
            @foreach ($experience as $employment)
                <section class="mb-4">
                    <header class="break-after-avoid">
                        <h3 class="font-semibold">{{ $employment['heading'] }}</h3>
                        @if ($employment['details'])
                            <p class="text-sm">{{ $employment['details'] }}</p>
                        @endif
                    </header>
                    @if ($employment['bullets'])
                        <ul class="mt-1 list-disc space-y-1 pl-5 text-sm">
                            @foreach ($employment['bullets'] as $bullet)
                                <li class="whitespace-pre-line">{{ $bullet }}</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </section>
    @endif

    @if ($technicalSkills)
        <section class="mt-5">
            <h2 class="mb-2 text-lg font-semibold">Technical Skills</h2>
            <p class="text-sm">{{ $technicalSkills }}</p>
        </section>
    @endif
</article>
