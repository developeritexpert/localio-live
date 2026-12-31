@if(count($tasks))
<div class="card card-bordered mb-3">
    <div class="card-inner">
        <h6>Background tasks</h6>
        <p class="text-soft small">You can leave this page. Files remain available for 48 hours after preparation. Refresh the batch list after a task finishes.</p>
        @foreach($tasks as $task)
            @php
                $active = in_array($task['status'], ['queued', 'running', 'finalizing']);
                $percent = floor(100 * $task['done'] / $task['total']);
                $actions = $active ? ['cancel'] : ($task['status'] === 'failed' ? ['retry', 'delete'] : ['delete']);
            @endphp
            <div class="border-top py-2" @if($active) data-working @endif>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <strong>{{ match ($task['kind']) {
                        'translation-import' => 'Translation results', 'translation-export' => 'Translation ZIP',
                        'create' => 'Create manual batches', default => 'ZIP · '.$task['mode']
                    } }}</strong>
                    <span class="text-soft small">{{ date('M j, H:i', $task['created']) }}</span>
                    <span class="badge bg-{{ in_array($task['status'], ['failed','partial']) ? 'danger' : ($active ? 'info' : 'secondary') }}">{{ ucfirst($task['status']) }}</span>
                    <span>{{ $task['done'] }} / {{ $task['total'] }} {{ $task['kind'] === 'create' ? 'businesses' : 'jobs' }}</span>
                    @if(!empty($task['eta'])) <span class="small text-soft">About {{ $task['eta'] }} min left</span> @endif
                    @if($task['status'] === 'ready')
                        @for($part = 1; $part <= $task['parts']; $part++)
                            <form method="POST" action="{{ route('content-gen.batch-jobs.work', [$task['id'], 'download']) }}">
                                @csrf
                                <input type="hidden" name="part" value="{{ $part }}">
                                <button class="btn btn-sm btn-primary">Download ZIP {{ $task['parts'] > 1 ? $part : '' }}</button>
                            </form>
                        @endfor
                    @endif
                    @foreach($actions as $action)
                        <form method="POST" action="{{ route('content-gen.batch-jobs.work', [$task['id'], $action]) }}"
                              @if($action !== 'retry') onsubmit="return confirm('This affects the background task only. Previously created batch jobs will remain. Continue?')" @endif>
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary">{{ ucfirst($action) }}</button>
                        </form>
                    @endforeach
                </div>
                @if($active)
                    <div class="progress mt-2"><div class="progress-bar progress-bar-striped progress-bar-animated" style="width: {{ $percent }}%">{{ $percent }}%</div></div>
                @endif
                @if(!empty($task['results']['completed']))
                    <details class="small mt-2"><summary>{{ count($task['results']['completed']) }} completed</summary>
                        <div class="text-break">#{{ implode(', #', $task['results']['completed']) }}</div>
                    </details>
                @endif
                @if(!empty($task['results']['failed']))
                    <details class="small mt-2 text-danger" open>
                        <summary>{{ count($task['results']['failed']) }} failed. Correct and re-upload only these files.</summary>
                        <ul>@foreach($task['results']['failed'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                    </details>
                @endif
                @if($task['error']) <div class="text-danger small">{{ $task['error'] }}</div> @endif
            </div>
        @endforeach
    </div>
</div>
@endif
