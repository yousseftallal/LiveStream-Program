@extends('admin.layout', ['title' => 'Home banners'])

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Home screen</div>
        <h1>Home page banners</h1>
        <p>Upload multiple images. Published banners rotate automatically from right to left every 3 seconds.</p>
    </div>
</div>

<section class="panel">
    <div class="panel-head">
        <div>
            <h2>Upload home banners</h2>
            <p>Each selected image becomes its own slide. JPG, PNG, or WebP; up to 10 MB per image and 12 images per upload.</p>
        </div>
    </div>
    <form method="post" action="{{ route('admin.home-banners.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-row">
            <div class="form-field">
                <label for="title">Shared title (optional)</label>
                <input class="field" id="title" name="title" maxlength="160" value="{{ old('title') }}">
            </div>
            <div class="form-field">
                <label for="images">Banner images</label>
                <input class="field" id="images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required>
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
        <p><button class="btn btn-primary" type="submit">Save banners</button></p>
    </form>
</section>

<section class="panel table-panel">
    <div class="table-toolbar">
        <h2>Uploaded home banners</h2>
        <span class="subtle">The app shows published images in display order and refreshes the carousel every 3 seconds.</span>
    </div>
    <div class="stack">
        @forelse($banners as $banner)
            <article class="detail" style="display:grid;grid-template-columns:minmax(120px,180px) minmax(0,1fr);gap:20px;align-items:start">
                <img src="{{ $banner->image_url }}" alt="{{ $banner->title }}" loading="lazy" style="width:100%;aspect-ratio:3.58;object-fit:cover;border-radius:14px;background:#f1eff7">
                <div>
                    <div class="panel-head">
                        <div>
                            <h2>{{ $banner->title }}</h2>
                            <p>#{{ $banner->id }} · {{ $banner->locale_code === '*' ? 'All languages' : strtoupper($banner->locale_code) }} · {{ $banner->status }}</p>
                        </div>
                    </div>
                    <form method="post" action="{{ route('admin.home-banners.update', $banner->id) }}" enctype="multipart/form-data">
                        @csrf
                        @method('PATCH')
                        <div class="form-row">
                            <div class="form-field">
                                <label for="title-{{ $banner->id }}">Title</label>
                                <input class="field" id="title-{{ $banner->id }}" name="title" maxlength="160" value="{{ $banner->title }}" required>
                            </div>
                            <div class="form-field">
                                <label for="image-{{ $banner->id }}">Replace image (optional)</label>
                                <input class="field" id="image-{{ $banner->id }}" name="image" type="file" accept="image/jpeg,image/png,image/webp">
                            </div>
                            <div class="form-field">
                                <label for="locale-{{ $banner->id }}">Language</label>
                                <select class="select" id="locale-{{ $banner->id }}" name="locale_code" required>
                                    <option value="*" @selected($banner->locale_code === '*')>All languages</option>
                                    <option value="ar" @selected($banner->locale_code === 'ar')>Arabic</option>
                                    <option value="en" @selected($banner->locale_code === 'en')>English</option>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="order-{{ $banner->id }}">Display order</label>
                                <input class="field" id="order-{{ $banner->id }}" name="sort_order" type="number" min="0" max="65535" value="{{ $banner->sort_order }}" required>
                            </div>
                            <div class="form-field">
                                <label for="status-{{ $banner->id }}">Publication</label>
                                <select class="select" id="status-{{ $banner->id }}" name="status" required>
                                    <option value="published" @selected($banner->status === 'published')>Published</option>
                                    <option value="draft" @selected($banner->status === 'draft')>Draft</option>
                                    <option value="archived" @selected($banner->status === 'archived')>Archived</option>
                                </select>
                            </div>
                        </div>
                        <button class="btn btn-soft" type="submit">Save changes</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="empty">No home banners yet. Upload one or more images above.</div>
        @endforelse
    </div>
    <div class="table-footer"><span>{{ $banners->total() }} banners</span>{{ $banners->links() }}</div>
</section>
@endsection
