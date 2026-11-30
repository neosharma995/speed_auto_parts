import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import ProductForm from './ProductForm';

export default function ProductCreate({ categories, brands, taxClasses, attributes, vehicles, allProducts = [] }) {
    return (
        <AdminLayout title="Add New Automotive Product">
            <ProductForm 
                categories={categories}
                brands={brands}
                taxClasses={taxClasses}
                attributes={attributes}
                vehicles={vehicles}
                allProducts={allProducts}
                isEditing={false}
            />
        </AdminLayout>
    );
}
