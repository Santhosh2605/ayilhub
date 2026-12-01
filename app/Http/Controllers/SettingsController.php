<?php

namespace App\Http\Controllers;

use App\Models\ApplicationSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $tabs = ['general', 'uploads', 'notifications', 'auth'];
        if ($request->user()?->isAdministrator()) {
            $tabs[] = 'storage';
        }

        $tab = in_array($request->query('tab'), $tabs, true)
            ? $request->query('tab')
            : 'general';

        return view('settings.index', [
            'tab' => $tab,
            'storagePath' => config('filesystems.disks.local.root'),
        ]);
    }

    public function updateStoragePath(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'storage_path' => ['required', 'string', 'max:2048'],
        ]);

        $requestedPath = trim($validated['storage_path']);
        if (! str_starts_with($requestedPath, DIRECTORY_SEPARATOR)) {
            return back()->withInput()->withErrors([
                'storage_path' => 'Enter an absolute server path, such as /home/data/ayilarc.',
            ]);
        }

        $currentRoot = realpath((string) config('filesystems.disks.local.root'))
            ?: rtrim((string) config('filesystems.disks.local.root'), DIRECTORY_SEPARATOR);

        try {
            if (! is_dir($requestedPath) && ! mkdir($requestedPath, 0770, true) && ! is_dir($requestedPath)) {
                throw new RuntimeException('The directory could not be created.');
            }

            $targetRoot = realpath($requestedPath);
            if ($targetRoot === false || ! is_writable($targetRoot)) {
                throw new RuntimeException('The directory is not writable by the web server.');
            }

            if ($targetRoot !== $currentRoot && $this->pathsOverlap($targetRoot, $currentRoot)) {
                throw new RuntimeException('Choose a path separate from the current diagram storage directory.');
            }

            $applicationRoot = realpath(base_path());
            if ($targetRoot !== $currentRoot && $applicationRoot && $this->isWithin($targetRoot, $applicationRoot)) {
                throw new RuntimeException('Store private diagrams outside the application directory.');
            }

            if ($targetRoot !== $currentRoot) {
                $source = Storage::disk('local');
                $destination = Storage::build(array_merge(config('filesystems.disks.local'), [
                    'root' => $targetRoot,
                    'throw' => true,
                ]));

                foreach ($source->allFiles() as $relativePath) {
                    if ($destination->exists($relativePath)) {
                        if (hash_file('sha256', $source->path($relativePath)) !== hash_file('sha256', $destination->path($relativePath))) {
                            throw new RuntimeException('The destination contains a different file with the same name.');
                        }

                        continue;
                    }

                    $stream = $source->readStream($relativePath);
                    if (! is_resource($stream)) {
                        throw new RuntimeException('A stored diagram could not be read.');
                    }

                    try {
                        $destination->writeStream($relativePath, $stream);
                    } finally {
                        fclose($stream);
                    }
                }
            }

            ApplicationSetting::updateOrCreate(
                ['name' => 'diagram_storage_path'],
                ['value' => $targetRoot],
            );
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->withErrors([
                'storage_path' => 'Could not use that path. Check that it is writable by the web server and outside the application directory.',
            ]);
        }

        return redirect()
            ->route('settings.index', ['tab' => 'storage'])
            ->with('status', 'Diagram storage path updated. Existing files were copied to the new location.');
    }

    private function isWithin(string $path, string $parent): bool
    {
        $parent = rtrim($parent, DIRECTORY_SEPARATOR);

        return $path === $parent || str_starts_with($path, $parent.DIRECTORY_SEPARATOR);
    }

    private function pathsOverlap(string $first, string $second): bool
    {
        return $this->isWithin($first, $second) || $this->isWithin($second, $first);
    }
}
