<?php

declare(strict_types=1);

namespace App\Models {
    use Illuminate\Database\Eloquent\Model;

    class User extends Model {}
}

namespace App\Http {
    use App\Models\User;
    use Illuminate\Foundation\Http\FormRequest;
    use Illuminate\Support\Facades\Http;

    class StoreUserRequest extends FormRequest
    {
        public function authorize(): bool
        {
            return false !== getenv('OPEN');
        }
    }

    class UserController
    {
        public function __construct()
        {
            random_int(1, 2);
        }

        public function index(): void {}

        public function show(User $user): void {}

        public function store(StoreUserRequest $request): void
        {
            (new User())->save();
        }
    }

    class TeamController
    {
        public function index(): void {}

        /** Not a route: apiResource() does not have the pages with the forms */
        public function create(): void {}
    }

    class PingController
    {
        public function __invoke(): void
        {
            Http::get('https://api.example.com/ping');
        }
    }

    class CheckAge
    {
        public function handle($request, \Closure $next)
        {
            return $next($request);
        }
    }
}

namespace App\Jobs {
    use Illuminate\Contracts\Queue\ShouldQueue;

    class CleanUp implements ShouldQueue
    {
        public function handle(): void
        {
            unlink('/tmp/x');
        }
    }
}

namespace App\Listeners {
    class Welcome
    {
        public function handle(object $event): void
        {
            time();
        }
    }
}

namespace App\Console {
    use Illuminate\Console\Command;

    class PruneCommand extends Command
    {
        protected $signature = 'users:prune {--days=30 : How many}';

        public function handle(): int
        {
            return time();
        }
    }
}
