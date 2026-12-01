<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_Category;
use App\Models\wsit_NewsletterSubscriber;
use App\Models\wsit_Product;

class wsit_HomeController extends wsit_Controller
{
    public function index(): string
    {
        $categoryModel = new wsit_Category();
        $productModel = new wsit_Product();

        $blocks = homepage_blocks();
        $featuredLimit = max(1, min(48, (int)($blocks['featured']['limit'] ?? 8)));
        $newLimit = max(1, min(48, (int)($blocks['new']['limit'] ?? 8)));

        $categories = $categoryModel->localized($categoryModel->all(true), app_locale());
        $featured = $productModel->localized($productModel->featured($featuredLimit), app_locale());
        $newArrivals = $productModel->localized($productModel->newArrivals($newLimit), app_locale());

        return $this->view('home/wsit_index', [
            'pageTitle'       => app_name() . ' | ' . site_setting('tagline_' . app_locale(), trans('tagline')),
            'pageDescription' => seo_default_description(),
            'canonicalUrl'    => seo_canonical_url(),
            'categories'      => $categories,
            'featured'        => $featured,
            'newArrivals'     => $newArrivals,
            'blocks'          => $blocks,
            'heroSlides'      => hero_slides(),
        ]);
    }

    public function newsletter(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/');
        }

        $email = trim((string)$request->input('newsletter_email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', trans('validate_email'));
            $this->redirect('/');
        }

        $subscribers = new wsit_NewsletterSubscriber();
        $subscribers->subscribe($email, app_locale());

        $this->flash('success', trans('subscribe_success'));
        $this->redirect('/');
    }
}