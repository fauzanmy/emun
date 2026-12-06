<?php
    /**
     * @file app/Views/dashboard/tags/edit.php
     * 
     * @var array<int, array<string, mixed>> $tag
     * 
     */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Edit Tag</h1>

        <a href="<?= url_to('dashboard.tags.index') ?>"
           class="btn btn-outline-secondary">
            Back to Tags
        </a>
    </div>

    <?php if (session()->has('error')): ?>
        <div class="alert alert-danger">
            <?= esc(session('error')) ?>
        </div>
    <?php endif ?>

    <div class="card">
        <div class="card-body">
            <form action="<?= url_to('dashboard.tags.update', $tag['id']) ?>"
                  method="post">
                <?= csrf_field() ?>

                <div class="mb-3">
                    <label for="name" class="form-label">Tag Name</label>

                    <input
                        type="text"
                        class="form-control <?= session('errors.name') ? 'is-invalid' : '' ?>"
                        id="name"
                        name="name"
                        value="<?= esc(old('name', $tag['name'])) ?>"
                        maxlength="100"
                        required
                    >

                    <?php if (session('errors.name')): ?>
                        <div class="invalid-feedback">
                            <?= esc(session('errors.name')) ?>
                        </div>
                    <?php endif ?>
                </div>

                <button type="submit" class="btn btn-primary">
                    Update Tag
                </button>

                <a href="<?= url_to('dashboard.tags.index') ?>"
                   class="btn btn-outline-secondary">
                    Cancel
                </a>
            </form>
        </div>
    </div>
</div>

<?= $this->endSection() ?>