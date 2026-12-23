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
                    <strong>{{ $task['kind'] === 'create' ? 'Create manual batches' : 'ZIP ? '.$task['mode'] }}</strong>
                    <span class="text-soft small">{{ date('M j, H:i', $task['created']) }}</span>
                    <span class="badge bg-{{ $task['status'] === 'failed' ? 'danger' : ($active ? 'info' : 'secondary') }}">{{ ucfirst($task['status']) }}</span>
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
                @if($task['error']) <div class="text-danger small">{{ $task['error'] }}</div> @endif
            </div>
        @endforeach
    </div>
</div>
@endif
