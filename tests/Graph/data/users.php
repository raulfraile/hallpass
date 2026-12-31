<?php

namespace Hallpass\Examples\Users;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class User {}

final class Account
{
    public function __construct(private Security $security) {}
    public function name(): void // does: user
    {
        $this->security->getUser();
    }
    public function enter(User $user): void // does: login
    {
        $this->security->login($user);
    }
    public function show(#[CurrentUser] User $user): void {} // does: user
    #[IsGranted('ROLE_ADMIN')] public function admin(): void {} // does: user
}
#[IsGranted('ROLE_ADMIN')]
final class Admin
{
    #[Route('/admin')] public function list(): void {} // does: user
    public function helper(): void {}
}
final class Shop
{
    /** @hallpass-does payment */
    public function refund(string $method): void // does: payment
    {
        $this->$method();
    }
    public function charge(): void {}
    public function buy(): void // does: payment
    {
        $this->charge();
    }
}

function cookies(ResponseHeaderBag $headers): void // does: cookie
{
    setcookie('a', 'b');
    $headers->setCookie(new \stdClass());
}
