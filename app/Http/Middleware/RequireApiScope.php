<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $scopes=$request->attributes->get('api_scopes',[]);
        if(!in_array($scope,$scopes,true)) return response()->json(['message'=>'API credential lacks the required scope.','required_scope'=>$scope],403);
        return $next($request);
    }
}
