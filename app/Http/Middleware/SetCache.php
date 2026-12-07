<?php

namespace App\Http\Middleware;

use Closure;

class SetCache
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if( isset(auth()->user()->set_denomination )) {
            session()->put('denomination', auth()->user()->set_denomination);
        }
        return $next($request);
    }
}
