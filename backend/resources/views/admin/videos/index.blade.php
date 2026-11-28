@extends('admin.layout', ['title' => 'Short video moderation'])

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Content safety</div>
            <h1>Short video review</h1>
            <p>Review video post metadata and set visibility. Source files remain in private storage.</p>
        </div>
        <span class="badge pending">{{ $videos->total() }} videos</span>
    </div>

    <section class="panel table-panel">
        <div class="table-toolbar">
            <div><h2>Video posts</h2><p class="subtle">Publish, hide or remove a post with a recorded moderation reason.</p></div>
            <form class="filters" method="get" action="{{ route('admin.videos.index') }}">
                <input class="field" name="q" value="{{ request('q') }}" placeholder="Search creator or caption" aria-label="Search short videos">
                <select class="select" name="status" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach(['draft', 'published', 'hidden', 'removed'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach
                </select>
                <select class="select" name="category_id" aria-label="Filter by video category"><option value="">All categories</option>@foreach($videoCategories as $category)<option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select>
                <button class="btn btn-soft" type="submit">Filter</button>
            </form>
        </div>
        @if(auth('admin')->user()->hasPermission('settings.manage'))
            <section class="panel table-panel">
                <div class="table-toolbar"><div><h2>Video categories</h2><p class="subtle">Categories are stored in the additive Phase 02 table and audited. Existing posts retain their category when a category is disabled.</p></div></div>
                <form method="post" action="{{ route('admin.videos.categories.store') }}" class="inline-form">@csrf<input class="field" name="slug" maxlength="64" placeholder="category-slug" required><input class="field" name="name" maxlength="100" placeholder="Category name" required><input class="field" name="sort_order" type="number" min="0" max="65535" value="0" aria-label="Category order" required><label class="text-note"><input type="checkbox" name="is_active" value="1" checked>Active</label><button class="btn btn-primary btn-xs" type="submit">Add category</button></form>
                <div class="table-wrap"><table><thead><tr><th>Slug</th><th>Name</th><th>Order</th><th>Status</th><th>Update</th></tr></thead><tbody>@forelse($videoCategories as $category)<tr><td>{{ $category->slug }}</td><td>{{ $category->name }}</td><td>{{ $category->sort_order }}</td><td><span class="badge {{ $category->is_active ? 'active' : 'disabled' }}">{{ $category->is_active ? 'Active' : 'Disabled' }}</span></td><td><form method="post" action="{{ route('admin.videos.categories.update', $category->id) }}" class="inline-form">@csrf @method('PATCH')<input class="field" name="name" value="{{ $category->name }}" maxlength="100" aria-label="Category name" required><input class="field" name="sort_order" type="number" value="{{ $category->sort_order }}" min="0" max="65535" aria-label="Category order" required><input type="hidden" name="is_active" value="0"><label class="text-note"><input type="checkbox" name="is_active" value="1" @checked($category->is_active)>Active</label><button class="btn btn-soft btn-xs" type="submit">Save</button></form></td></tr>@empty<tr><td colspan="5" class="empty">No categories have been configured.</td></tr>@endforelse</tbody></table></div>
            </section>
        @endif
        <div class="table-wrap">
            <table>
                <thead><tr><th>Creator</th><th>Caption</th><th>Category</th><th>Assets</th><th>Processing</th><th>Visibility</th><th>Status</th><th>Created</th><th>Moderation</th></tr></thead>
                <tbody>
                @forelse($videos as $video)
                    <tr>
                        <td><strong>{{ '@'.$video->username }}</strong><small class="text-note"> · #{{ $video->user_id }}</small></td>
                        <td><a href="{{ route('admin.videos.show', $video->id) }}"><div class="video-caption">{{ $video->content_text ?: 'No caption' }}</div></a></td>
                        <td>{{ $video->category_name ?: 'Uncategorized' }}</td>
                        <td>{{ $video->video_asset_count }} · {{ number_format((int) $video->video_bytes / 1048576, 1) }} MB</td>
                        <td><span class="badge {{ $video->processing_status ?: 'failed' }}">{{ $video->processing_status ?: 'missing asset' }}</span></td>
                        <td>{{ ucfirst($video->visibility) }}</td>
                        <td><span class="badge {{ $video->status }}">{{ $video->status }}</span></td>
                        <td>{{ $video->created_at }}</td>
                        <td>
                            @if($video->status !== 'removed')
                                <form class="video-review" method="post" action="{{ route('admin.videos.moderate', $video->id) }}">
                                    @csrf
                                    <input class="field" name="reason" maxlength="1000" placeholder="Reason (required)" aria-label="Moderation reason" required>
                                    <div class="inline-form">
                                        @if($video->status !== 'published')<button class="btn btn-success btn-xs" name="action" value="publish" type="submit" @disabled($video->processing_status !== 'processed') data-confirm="Publish this short video?">Publish</button>@endif
                                        @if($video->status !== 'hidden')<button class="btn btn-soft btn-xs" name="action" value="hide" type="submit" data-confirm="Hide this short video?">Hide</button>@endif
                                        <button class="btn btn-danger btn-xs" name="action" value="remove" type="submit" data-confirm="Remove this short video?">Remove</button>
                                    </div>
                                </form>
                            @else
                                <span class="text-note">Removed</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="empty">No short videos match these filters.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer"><span>Showing {{ $videos->firstItem() ?? 0 }}–{{ $videos->lastItem() ?? 0 }} of {{ $videos->total() }}</span>{{ $videos->links('admin.partials.pagination') }}</div>
    </section>
@endsection
