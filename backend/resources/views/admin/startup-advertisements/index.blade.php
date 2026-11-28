@extends('admin.layout', ['title' => 'Startup ads'])

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Mobile startup screen</div>
        <h1>Startup advertisements</h1>
        <p>Choose the image shown while the app checks the user session and prepares the home screen.</p>
    </div>
</div>

<section class="panel">
    <div class="panel-head">
        <div>
            <h2>Upload an advertisement</h2>
            <p>Portrait images work best. Use JPG, PNG, or WebP up to 10 MB.</p>
        </div>
    </div>
    <form method="post" action="{{ route('admin.startup-advertisements.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-row">
            <div class="form-field">
                <label for="title">Internal title</label>
                <input class="field" id="title" name="title" maxlength="160" value="{{ old('title') }}" required>
            </div>
            <div class="form-field">
                <label for="image">Advertisement image</label>
                <input class="field" id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <div class="form-field">
                <label for="locale_code">Language</label>
                <select class="select" id="locale_code" name="locale_code" required>
                    <option value="*" @selected(old('locale_code', '*') === '*')>All languages</option>
                    <option value="ar" @selected(old('locale_code') === 'ar')>Arabic</option>
                    <option value="en" @selected(old('locale_code') === 'en')>English</option>
                </select>
            </div>
            <div class="form-field">
                <label for="sort_order">Display order</label>
                <input class="field" id="sort_order" name="sort_order" type="number" min="0" max="65535" value="{{ old('sort_order', 0) }}" required>
            </div>
            <div class="form-field">
                <label for="status">Publication</label>
                <select class="select" id="status" name="status" required>
                    <option value="published" @selected(old('status', 'published') === 'published')>Publish now</option>
                    <option value="draft" @selected(old('status') === 'draft')>Keep as draft</option>
                </select>
            </div>
        </div>
        <p><button class="btn btn-primary" type="submit">Save advertisement</button></p>
    </form>
</section>

<section class="panel table-panel">
    <div class="table-toolbar">
        <h2>Uploaded startup images</h2>
        <span class="subtle">The app uses the first published image for its language.</span>
    </div>
    <div class="stack">
        @forelse($advertisements as $advertisement)
            <article class="detail" style="display:grid;grid-template-columns:100px minmax(0,1fr);gap:20px;align-items:start">
                <img src="{{ $advertisement->image_url }}" alt="{{ $advertisement->title }}" loading="lazy" style="width:100px;height:150px;object-fit:cover;border-radius:14px;background:#f1eff7">
                <div>
                    <div class="panel-head">
                        <div>
                            <h2>{{ $advertisement->title }}</h2>
                            <p>#{{ $advertisement->id }} · {{ $advertisement->locale_code === '*' ? 'All languages' : strtoupper($advertisement->locale_code) }} · {{ $advertisement->status }}</p>
                        </div>
                    </div>
                    <form method="post" action="{{ route('admin.startup-advertisements.update', $advertisement->id) }}" enctype="multipart/form-data">
                        @csrf
                        @method('PATCH')
                        <div class="form-row">
                            <div class="form-field">
                                <label for="title-{{ $advertisement->id }}">Title</label>
                                <input class="field" id="title-{{ $advertisement->id }}" name="title" maxlength="160" value="{{ $advertisement->title }}" required>
                            </div>
                            <div class="form-field">
                                <label for="image-{{ $advertisement->id }}">Replace image (optional)</label>
                                <input class="field" id="image-{{ $advertisement->id }}" name="image" type="file" accept="image/jpeg,image/png,image/webp">
                            </div>
                            <div class="form-field">
                                <label for="locale-{{ $advertisement->id }}">Language</label>
                                <select class="select" id="locale-{{ $advertisement->id }}" name="locale_code" required>
                                    <option value="*" @selected($advertisement->locale_code === '*')>All languages</option>
                                    <option value="ar" @selected($advertisement->locale_code === 'ar')>Arabic</option>
                                    <option value="en" @selected($advertisement->locale_code === 'en')>English</option>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="order-{{ $advertisement->id }}">Display order</label>
                                <input class="field" id="order-{{ $advertisement->id }}" name="sort_order" type="number" min="0" max="65535" value="{{ $advertisement->sort_order }}" required>
                            </div>
                            <div class="form-field">
                                <label for="status-{{ $advertisement->id }}">Publication</label>
                                <select class="select" id="status-{{ $advertisement->id }}" name="status" required>
                                    <option value="published" @selected($advertisement->status === 'published')>Published</option>
                                    <option value="draft" @selected($advertisement->status === 'draft')>Draft</option>
                                    <option value="archived" @selected($advertisement->status === 'archived')>Archived</option>
                                </select>
                            </div>
                        </div>
                        <button class="btn btn-soft" type="submit">Save changes</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="empty">No startup advertisements yet. Upload an image above to add one.</div>
        @endforelse
    </div>
    <div class="table-footer"><span>{{ $advertisements->total() }} advertisements</span>{{ $advertisements->links() }}</div>
</section>
@endsection
