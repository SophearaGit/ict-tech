<?php

namespace App\Support;

use App\Exceptions\ImageNotSaved;
use ErrorException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

/**
 * Saves and removes product pictures. The folder is `config('shop.product_images.dir')`, read on every call so
 * tests can point it at a temporary folder. What goes into the product's `image` column is the picture's site
 * address (`/uploads/products/<random>.png`), never the name the admin's file had. A picture that is a web
 * address (the old starting data uses Unsplash links) is not ours: `delete()` ignores it.
 */
class ProductImageStorage
{
    /** What a picture may be, by the type PHP detects from the file's content. */
    private const EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /** Save the uploaded picture under a random name and return the value for the product's `image` column. */
    public function store(UploadedFile $file): string
    {
        $extension = self::EXTENSIONS[$file->getMimeType()]
            ?? throw new InvalidArgumentException('Unsupported picture type: '.$file->getMimeType());

        $dir = config('shop.product_images.dir');
        $name = bin2hex(random_bytes(16)).'.'.$extension;

        try {
            File::ensureDirectoryExists($dir);
            $file->move($dir, $name);
        } catch (ErrorException|FileException $e) {
            // Typically: the folder does not exist yet and public/ is not writable by the web server's user.
            throw new ImageNotSaved("Could not save the picture into {$dir}: ".$e->getMessage(), 0, $e);
        }

        return $this->prefix().$name;
    }

    /**
     * Delete a stored picture. Nothing to do (and no error) for null, a web address, or a file that is already
     * gone. Only a value inside our own address prefix is ever acted on, and only its file name is used
     * (basename), so a stored value can never point the delete outside the picture folder.
     */
    public function delete(?string $image): void
    {
        if ($image === null || ! str_starts_with($image, $this->prefix())) {
            return;
        }

        File::delete(config('shop.product_images.dir').DIRECTORY_SEPARATOR.basename(substr($image, strlen($this->prefix()))));
    }

    /** The start of every picture address we store, for example `/uploads/products/`. */
    private function prefix(): string
    {
        return '/'.trim(config('shop.product_images.path'), '/').'/';
    }
}
