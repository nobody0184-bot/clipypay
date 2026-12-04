const { ethers, network } = require("hardhat");

async function main() {
  if (network.name !== "bscTestnet" || network.config.chainId !== 97) {
    throw new Error(
      "Refusing deployment: select the configured BSC Testnet (chain ID 97) network.",
    );
  }

  const actualNetwork = await ethers.provider.getNetwork();
  if (actualNetwork.chainId !== 97n) {
    throw new Error(
      `Refusing deployment: RPC reports chain ID ${actualNetwork.chainId}, expected 97.`,
    );
  }

  const [deployer] = await ethers.getSigners();
  if (!deployer) {
    throw new Error(
      "Set BSC_TESTNET_DEPLOYER_PRIVATE_KEY to a dedicated, funded testnet account in test-token/.env.",
    );
  }

  const configuredOwner = process.env.TEST_TOKEN_OWNER;
  const owner = configuredOwner || deployer.address;
  if (!ethers.isAddress(owner)) {
    throw new Error("TEST_TOKEN_OWNER must be a valid EVM address.");
  }

  const token = await ethers.deployContract("ClipyPayTestUSDT", [owner]);
  await token.waitForDeployment();
  const deploymentReceipt = await token.deploymentTransaction().wait();

  console.log("Network: BSC Testnet (chain ID 97)");
  console.log("Token: ClipyPay Test USDT (cUSDT)");
  console.log("Contract:", await token.getAddress());
  console.log("Deployment block:", deploymentReceipt.blockNumber);
  console.log("Owner:", await token.owner());
  console.log("Deployer:", deployer.address);
  console.log("This unofficial test token is not official USDT.");
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
