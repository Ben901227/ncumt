@extends('basic.main')

@section('title',  '創建公告')

@section('content')
<main id="main">
  <section id="contact" class="contact mb-5">
    <div class="container" data-aos="fade-up">

      <div class="row">
        <div class="col-lg-12 text-center">
          <h1 class="page-title">創建公告</h1>
        </div>
      </div>
      <!-- Start Form -->
      <div class="row justify-content-center">
        <div class = "col-md-8 ">
          <div class="form">
            <form action="{{ route('post.store') }}" method="POST" id="createRecordForm" class="createRecordForm">
              @csrf
              <div class="form-group">
                <label for="title" class="form-label">公告標題</label>                    
                <input type="text" name="title" class="form-control" id="title" placeholder="請輸入公告標題" value="{{ old('title') }}" required>
                @error('title') <span class="text-danger">{{ $message }}</span> @enderror
              </div>

              <div class="row">
                <div class="form-group col-md-6">
                  <label for="type" class="form-label">公告類別</label>
                  <select id="type" name="type" class="form-select" required>
                    <option {{ old('type') === null ? 'selected' : '' }} disabled value="">請選擇公告類別</option>
                    <option value="0"{{ old('type') === '0' ? ' selected' : '' }}>隊伍相關</option>
                    <option value="1"{{ old('type') === '1' ? ' selected' : '' }}>社課相關</option>
                    <option value="2"{{ old('type') === '2' ? ' selected' : '' }}>其他</option>
                  </select>
                  @error('type') <span class="text-danger">{{ $message }}</span> @enderror
                </div>
                <div class="form-group col-md-6">
                  <label for="pin" class="form-label">公告置頂</label>
                  <select id="pin" name="pin" class="form-select" required>
                    <option {{ old('pin') === null ? 'selected' : '' }} disabled value="">請選擇是否置頂</option>
                    <option value="0"{{ old('pin') === '0' ? ' selected' : '' }}>非置頂</option>
                    <option value="1"{{ old('pin') === '1' ? ' selected' : '' }}>置頂</option>
                  </select>
                  @error('pin') <span class="text-danger">{{ $message }}</span> @enderror
                </div>
              </div>
              <div class="form-group ">
                  <label for="expired_at">過期時間</label>
                  <input type="datetime-local" class="form-control" id="expired_at" name="expired_at" value="{{ old('expired_at') }}" required>
                  @error('expired_at') <span class="text-danger">{{ $message }}</span> @enderror
                </div>
              <div class="form-group">  
                    <label for="CKeditor" class="form-label">內容</label>
                    <textarea rows="10" style="height:100%" class="form-control" id="CKeditor" name="content">{{ old('content') }}</textarea>
                    @error('content') <span class="text-danger">{{ $message }}</span> @enderror
                </div>
             
              <div class="row">
                <div class="text-center">
                  <button type="submit">新增公告</button>
                </div>
              </div>
            </form>
          </div>
        </div> 
      </div>
      <!-- End Form -->
    </div>
  </section>
</main><!-- End #main -->

<script src="https://cdn.ckeditor.com/ckeditor5/35.4.0/classic/ckeditor.js"></script>

<!-- <script src="https://cdn.jsdelivr.net/npm/ckeditor5-build-classic-with-image-resize@12.4.0/build/ckeditor.min.js"></script> -->

<script>
    ClassicEditor.create(document.querySelector("#CKeditor"), {
      toolbar: [ 'undo', 'redo', '|', 'Heading', 
        '|', 'bold', 'italic', 'link', 'numberedList', 'bulletedList' ],
    }).catch((error) => {
       console.error(error);
    });
</script>
@endsection