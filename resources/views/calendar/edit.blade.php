@extends('basic.main')

@section('title',  '編輯活動')

@section('content')
<main id="main">
  <section id="contact" class="contact mb-5">
    <div class="container" data-aos="fade-up">

      <div class="row">
        <div class="col-lg-12 text-center">
          <h1 class="page-title">編輯活動</h1>
        </div>
      </div>
      <!-- Start Form -->
      <div class="row justify-content-center">
        <div class = "col-md-8 ">
          <div class="form">
            <form action="{{ route('calendar.update', $event->id) }}" method="POST" id="createRecordForm" class="createRecordForm">
              @csrf
              @method('PUT')
              <div class="row">
                <div class="form-group col-md-8">
                  <label for="title" class="form-label">公告標題</label>                    
                  <input type="text" name="title" class="form-control" id="title" value="{{ old('title', $event->title) }}" required>
                  @error('title') <span class="text-danger">{{ $message }}</span> @enderror
                </div>
                <div class="form-group col-md-4">
                  <label for="category" class="form-label">活動類別</label>
                  <select id="category" name="category" class="form-select" required>
                    <option value="0" {{ old('category', $event->category) == 0 ? 'selected' : ''}}>爬山</option>
                    <option value="1" {{ old('category', $event->category) == 1 ? 'selected' : ''}}>溯溪</option>
                    <option value="2" {{ old('category', $event->category) == 2 ? 'selected' : ''}}>社課</option>
                    <option value="3" {{ old('category', $event->category) == 3 ? 'selected' : ''}}>開會</option>
                    <option value="4" {{ old('category', $event->category) == 4 ? 'selected' : ''}}>山防</option>
                  </select>
                  @error('category') <span class="text-danger">{{ $message }}</span> @enderror
                </div>
              </div>
              <div class="form-group ">
                <label for="start">開始時間</label>
                <input type="datetime-local" class="form-control" id="start" name="start" value="{{ old('start', $event->start) }}" required>
                @error('start') <span class="text-danger">{{ $message }}</span> @enderror
              </div>
              <div class="form-group ">
                <label for="end">結束時間</label>
                <input type="datetime-local" class="form-control" id="end" name="end" value="{{ old('end', $event->end) }}" required>
                @error('end') <span class="text-danger">{{ $message }}</span> @enderror
              </div>
              <div class="row">
                <div class="text-center">
                  <button type="submit">更新活動</button>
                  <button type="button" onclick="document.getElementById('deleteEventForm').submit()">刪除活動</button>
                </div>
              </div>
            </form>
            <form action="{{ route('calendar.delete', $event->id) }}" method="POST" id="deleteEventForm" class="d-none">
              @csrf
              @method('DELETE')
            </form>
          </div>
        </div> 
      </div>
      <!-- End Form -->
    </div>
  </section>
</main><!-- End #main -->
@endsection