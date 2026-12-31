<?php

namespace Hallpass\Examples\Laravel;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

final class Post extends Model {}

final class User extends Model
{
    public function posts(): HasMany // does: database.read: Hallpass\Examples\Laravel\Post
    {
        return $this->hasMany(Post::class);
    }

    public function scopeFresh(Builder $query): void // does: clock
    {
        $query->where('created_at', now());
    }
}

final class SendInvoice
{
    use Dispatchable;
}

final class Controller
{
    use AuthorizesRequests;

    public function show(): void // does: user
    {
        $this->authorize('view');
    }
}

function facades(): void // does: cache; database.read: users; database.write: users (all rows); disk.write; email; log; network: api.example.com
{
    DB::select('SELECT * FROM users');
    DB::update('UPDATE users SET name = ?', ['x']);
    Http::get('https://api.example.com/x');
    Cache::get('x');
    Storage::put('x', 'y');
    Mail::send('x');
    Log::warning('x');
}
function harmless(UploadedFile $file): void
{
    config('app.name');
    Cache::store('redis');
    Storage::path('x');
    DB::transaction(static fn() => 1);
    $file->getClientOriginalName();
}
function upload(UploadedFile $file): void // does: disk.write
{
    $file->store('x');
}
function tables(): void // does: database.delete: users; database.read: posts, users
{
    DB::table('users as u')->where('id', 1)->join('posts as p', 'x')->get();
    DB::table('users')->where('id', 1)->delete();
}
function models(): void // does: database.read: Hallpass\Examples\Laravel\User
{
    User::where('id', 1)->latest()->first();
    User::query()->where('id', 1)->first();
}
function writes(User $user): void // does: database.read: Hallpass\Examples\Laravel\User; database.write: Hallpass\Examples\Laravel\User
{
    User::where('id', 1)->update(['name' => 'x']);
    User::find(1)->save();
    $user->getKey();
}
function save(User $user): void // does: database.write: Hallpass\Examples\Laravel\User
{
    $user->save();
}
function scopes(): void // does: clock; database.read: Hallpass\Examples\Laravel\User
{
    User::fresh()->latest();
}
function relation(User $user): void // does: database.read: Hallpass\Examples\Laravel\Post
{
    foreach ($user->posts as $post) {
        $user->name;
    }
}
function relationWrite(User $user): void // does: database.read: Hallpass\Examples\Laravel\Post; database.write: *
{
    $user->posts()->create(['title' => 'x']);
}
function jobs(): void // does: message: Hallpass\Examples\Laravel\SendInvoice
{
    SendInvoice::dispatch(1);
    event(new SendInvoice());
}
function variable(): void // does: database.read: Hallpass\Examples\Laravel\User; unknown: ->delete() on an object of unknown type
{
    $query = User::where('id', 1);
    $query->delete();
}
