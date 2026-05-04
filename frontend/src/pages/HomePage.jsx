import React from "react";
import ProductList from "../components/ProductList";
import AIRecommendations from "../components/AIRecommendations";
import AIChatbot from "../components/AIChatbot";

const HomePage = () => {
  return (
    <div className="container mx-auto py-8">
      <h1 className="text-2xl font-bold mb-4">المنتجات</h1>
      <ProductList />
      <AIRecommendations />
      <AIChatbot />
    </div>
  );
};

export default HomePage;
